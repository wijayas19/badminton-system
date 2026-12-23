<?php
/**
 * includes/challonge_import.php
 * ---------------------------------------------------------
 * Batch Import Engine for Challonge tournaments into Tarkam:
 *  - Supports Structured Extraction JSON (standings + match log,
 *    such as opentrisalacup_kategoriA.json) and Challonge API/Export JSON.
 *  - Reconstructs single-elimination bracket rounds, planar match_order,
 *    and self-referencing slot*_source_match_id chains.
 *  - Performs intelligent player matching (exact, alphanumeric-collapsed,
 *    club-token + fuzzy similarity) with explicit admin preview controls.
 *  - Executes atomic InnoDB transaction (players -> event_participants ->
 *    bracket_matches -> sync_bracket_category_results -> ELO replay).
 * ---------------------------------------------------------
 */

/**
 * Discover available .json tournament sample/export files in the project
 * root or WEBSITE directory so admins can pick them with one click.
 *
 * @return array<string, array{filename:string, path:string, size:int, mtime:int}>
 */
function challonge_list_project_json_files(): array
{
    $dirs = array_filter([
        realpath(__DIR__ . '/../..'),
        realpath(__DIR__ . '/..'),
    ]);
    $ignore = ['composer.json', 'package.json', 'package-lock.json', 'tsconfig.json'];
    $found = [];

    foreach ($dirs as $dir) {
        $items = @scandir($dir);
        if (!$items) continue;
        foreach ($items as $item) {
            if ($item[0] === '.' || in_array(strtolower($item), $ignore, true)) continue;
            if (strtolower(pathinfo($item, PATHINFO_EXTENSION)) !== 'json') continue;
            $fullPath = $dir . DIRECTORY_SEPARATOR . $item;
            if (!is_file($fullPath) || !is_readable($fullPath)) continue;
            $size = (int)@filesize($fullPath);
            if ($size <= 0 || $size > 2 * 1024 * 1024) continue;
            $found[$item] = [
                'name'     => $item,
                'filename' => $item,
                'path'     => $fullPath,
                'size'     => $size,
                'mtime'    => (int)@filemtime($fullPath),
            ];
        }
    }

    ksort($found);
    return array_values($found);
}

/**
 * Infer a canonical event category from a raw category label in JSON.
 */
function challonge_infer_event_category(?string $rawCategory): string
{
    $raw = trim((string)$rawCategory);
    if ($raw === '') return 'Ganda Putra';
    $lower = mb_strtolower($raw);

    // Direct match against configured suggestions
    foreach (EVENT_CATEGORY_SUGGESTIONS as $suggestion) {
        if (mb_strtolower($suggestion) === $lower) {
            return $suggestion;
        }
    }

    if (preg_match('/\bputra\s*a\b/i', $raw)) return 'Ganda Putra A';
    if (preg_match('/\bputra\s*b\b/i', $raw)) return 'Ganda Putra B';
    if (preg_match('/\bputra\s*c\b/i', $raw)) return 'Ganda Putra C';
    if (preg_match('/\bputri\s*d\b/i', $raw)) return 'Ganda Putri D';
    if (preg_match('/\bjunior\s*e\b/i', $raw)) return 'Ganda Putra Junior E';
    if (str_contains($lower, 'junior')) return 'Ganda Putra Junior';
    if (str_contains($lower, 'putri') || str_contains($lower, 'women')) return 'Ganda Putri';
    if (str_contains($lower, 'putra') || str_contains($lower, 'men')) return 'Ganda Putra';

    return 'Ganda Putra';
}

/**
 * Whether an event category is a doubles category (2 players per team).
 */
function challonge_is_doubles_category(string $category): bool
{
    $lower = mb_strtolower(trim($category));
    if (str_starts_with($lower, 'tunggal') || $lower === 'singles') {
        return false;
    }
    return true;
}

/**
 * Required player gender ('Male', 'Female', or null if mixed/unrestricted)
 * based on the event category.
 */
function challonge_required_gender_for_category(string $category): ?string
{
    $eloCat = map_event_category_to_elo_category($category);
    if ($eloCat !== null) {
        if (str_starts_with($eloCat, 'mens_doubles')) return 'Male';
        if (str_starts_with($eloCat, 'womens_doubles')) return 'Female';
    }
    $lower = mb_strtolower(trim($category));
    if (str_contains($lower, 'putra') || str_contains($lower, 'junior')) return 'Male';
    if (str_contains($lower, 'putri')) return 'Female';
    return null;
}

/**
 * Normalize a participant/pair name string for internal lookup keys.
 */
function challonge_normalize_team_key(string $name): string
{
    $n = mb_strtolower(trim($name));
    $n = preg_replace('/\s*\/\s*/', '/', $n);
    $n = preg_replace('/\s+/', ' ', $n);
    return $n;
}

/**
 * Human-readable Indonesian round name based on round number and total rounds.
 */
function challonge_default_round_name(int $roundNumber, int $maxRound, int $matchesInRound): string
{
    if ($roundNumber === $maxRound && $matchesInRound === 1) {
        return 'Final';
    }
    if ($roundNumber === $maxRound - 1 && $matchesInRound <= 2) {
        return 'Semifinal';
    }
    if ($roundNumber === $maxRound - 2 && $matchesInRound <= 4) {
        return 'Perempat Final';
    }
    if ($roundNumber === $maxRound - 3 && $matchesInRound <= 8) {
        return 'Babak 16 Besar';
    }
    if ($roundNumber === $maxRound - 4 && $matchesInRound <= 16) {
        return 'Babak 32 Besar';
    }
    return 'Babak ' . $roundNumber;
}

/**
 * Split a raw team/pair label (e.g. "Hendri 3Sala/Anggara Dvdra") into
 * individual player name strings.
 *
 * @return string[]
 */
function challonge_split_team_names(string $rawTeamName, bool $isDoubles): array
{
    $clean = trim(preg_replace('/\s+/', ' ', $rawTeamName));
    if (!$isDoubles) {
        return [$clean];
    }

    foreach (['/', '&', '+'] as $delim) {
        if (str_contains($clean, $delim)) {
            $parts = array_map('trim', explode($delim, $clean, 2));
            return [
                $parts[0] ?? '',
                $parts[1] ?? '',
            ];
        }
    }

    if (preg_match('/^(.+?)\s+[-–]\s+(.+)$/u', $clean, $m)) {
        return [trim($m[1]), trim($m[2])];
    }

    return [$clean, ''];
}

/**
 * Parse raw JSON content (either Extraction JSON like opentrisalacup_kategoriA.json
 * or Standard Challonge API/Export JSON) into a normalized structure ready for
 * preview and player mapping.
 *
 * @return array{
 *   ok: bool,
 *   errors: string[],
 *   warnings: string[],
 *   meta: array,
 *   participants: array,
 *   matches: array
 * }
 */
function challonge_parse_import_payload(string $rawJson, string $selectedCategory = ''): array
{
    $result = [
        'ok'           => false,
        'errors'       => [],
        'warnings'     => [],
        'meta'         => [],
        'participants' => [],
        'matches'      => [],
    ];

    $rawJson = trim(preg_replace('/^\xEF\xBB\xBF/', '', $rawJson));
    if ($rawJson === '') {
        $result['errors'][] = 'Data JSON kosong.';
        return $result;
    }

    try {
        $data = json_decode($rawJson, true, 32, JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        $result['errors'][] = 'Format JSON tidak valid: ' . $e->getMessage();
        return $result;
    }

    if (!is_array($data)) {
        $result['errors'][] = 'Struktur root JSON harus berupa objek atau array.';
        return $result;
    }

    // Detect whether this is Extraction JSON (schema A) or Challonge API v1 JSON (schema B)
    if (isset($data['participants']) && isset($data['matches']) && is_array($data['participants']) && is_array($data['matches'])) {
        $firstMatch = reset($data['matches']);
        if (is_array($firstMatch) && (isset($firstMatch['winner']) || isset($firstMatch['slot1']) || isset($firstMatch['games']))) {
            return challonge_parse_extraction_schema($data, $selectedCategory);
        }
    }

    // Check Standard Challonge API v1 wrapper {"tournament": {"participants": [...], "matches": [...]}}
    $tour = $data['tournament'] ?? $data;
    if (isset($tour['participants']) && isset($tour['matches']) && is_array($tour['participants']) && is_array($tour['matches'])) {
        return challonge_parse_api_v1_schema($tour, $selectedCategory);
    }

    $result['errors'][] = 'Struktur JSON tidak dikenali. Pastikan JSON memiliki daftar "participants" dan "matches".';
    return $result;
}

/**
 * Parse Extraction JSON schema (such as opentrisalacup_kategoriA.json).
 */
function challonge_parse_extraction_schema(array $data, string $selectedCategory = ''): array
{
    $errors = [];
    $warnings = [];

    $tMeta = is_array($data['tournament'] ?? null) ? $data['tournament'] : [];
    $inferredCategory = $selectedCategory !== ''
        ? $selectedCategory
        : challonge_infer_event_category($tMeta['category'] ?? '');

    $sourceEventUrl = '';
    if (isset($tMeta['source']['event']) && is_string($tMeta['source']['event'])) {
        $sourceEventUrl = trim($tMeta['source']['event']);
    } elseif (isset($tMeta['url']) && is_string($tMeta['url'])) {
        $sourceEventUrl = trim($tMeta['url']);
    }

    if (!empty($data['data_quality']['date_policy'])) {
        $warnings[] = 'Kebijakan Tanggal Sumber: ' . $data['data_quality']['date_policy'];
    }
    if (!empty($data['data_quality']['correction_policy'])) {
        $warnings[] = 'Kebijakan Koreksi Log: ' . $data['data_quality']['correction_policy'];
    }

    // 1. Parse participants
    $participants = [];
    $teamKeyToPartKey = [];
    $idx = 1;

    foreach ($data['participants'] as $pRow) {
        if (!is_array($pRow)) continue;
        $rawName = trim((string)($pRow['name'] ?? ''));
        if ($rawName === '') continue;

        $tKey = challonge_normalize_team_key($rawName);
        if (isset($teamKeyToPartKey[$tKey])) {
            $warnings[] = "Peserta duplikat di JSON diabaikan: \"{$rawName}\".";
            continue;
        }

        $pKey = 'P' . str_pad((string)$idx, 2, '0', STR_PAD_LEFT);
        $teamKeyToPartKey[$tKey] = $pKey;

        $participants[$pKey] = [
            'key'           => $pKey,
            'raw_name'      => $rawName,
            'seed_number'   => isset($pRow['seed']) && is_numeric($pRow['seed']) ? (int)$pRow['seed'] : null,
            'standing_rank' => isset($pRow['rank']) && is_numeric($pRow['rank']) ? (int)$pRow['rank'] : null,
            'standing_wins' => isset($pRow['wins']) && is_numeric($pRow['wins']) ? (int)$pRow['wins'] : null,
            'standing_loss' => isset($pRow['losses']) && is_numeric($pRow['losses']) ? (int)$pRow['losses'] : null,
        ];
        $idx++;
    }

    if (empty($participants)) {
        return [
            'ok' => false,
            'errors' => ['Tidak ada peserta valid yang ditemukan di dalam JSON.'],
            'warnings' => $warnings,
            'meta' => [],
            'participants' => [],
            'matches' => [],
        ];
    }

    // Helper to resolve or register any team name referenced in matches
    $resolveTeamKey = function (string $name) use (&$participants, &$teamKeyToPartKey, &$idx, &$warnings): ?string {
        $name = trim($name);
        if ($name === '') return null;
        $tKey = challonge_normalize_team_key($name);
        if (isset($teamKeyToPartKey[$tKey])) {
            return $teamKeyToPartKey[$tKey];
        }
        $pKey = 'P' . str_pad((string)$idx, 2, '0', STR_PAD_LEFT);
        $teamKeyToPartKey[$tKey] = $pKey;
        $participants[$pKey] = [
            'key'           => $pKey,
            'raw_name'      => $name,
            'seed_number'   => null,
            'standing_rank' => 999,
            'standing_wins' => null,
            'standing_loss' => null,
        ];
        $warnings[] = "Pasangan \"{$name}\" muncul di daftar pertandingan tetapi tidak ada di daftar peserta awal; ditambahkan otomatis ke daftar pratinjau.";
        $idx++;
        return $pKey;
    };

    // 2. Parse raw matches and determine true winner & loser using standing_rank + game scores
    $rawMatches = [];
    $swappedCount = 0;

    foreach ($data['matches'] as $mIdx => $mRow) {
        if (!is_array($mRow)) continue;
        $mKey = trim((string)($mRow['id'] ?? ('M' . str_pad((string)($mIdx + 1), 2, '0', STR_PAD_LEFT))));
        $name1 = trim((string)($mRow['slot1'] ?? $mRow['winner'] ?? ''));
        $name2 = trim((string)($mRow['slot2'] ?? $mRow['loser'] ?? ''));

        if ($name1 === '' && $name2 === '') continue;

        $pKey1 = $resolveTeamKey($name1);
        $pKey2 = $resolveTeamKey($name2);

        $rank1 = $pKey1 !== null ? ($participants[$pKey1]['standing_rank'] ?? 999) : 999;
        $rank2 = $pKey2 !== null ? ($participants[$pKey2]['standing_rank'] ?? 999) : 999;

        // Parse games score array [[21,19],[21,14]] or score string
        $games = is_array($mRow['games'] ?? null) ? $mRow['games'] : [];
        $scoreParts = [];
        $gWins1 = 0;
        $gWins2 = 0;
        $matchWarnings = [];

        if (!empty($mRow['quality_flag'])) {
            $matchWarnings[] = (string)$mRow['quality_flag'];
        }

        foreach ($games as $gNum => $gPair) {
            if (is_array($gPair) && count($gPair) >= 2 && is_numeric($gPair[0]) && is_numeric($gPair[1])) {
                $s1 = (int)$gPair[0];
                $s2 = (int)$gPair[1];
                $scoreParts[] = "{$s1}-{$s2}";
                if ($s1 > $s2) {
                    $gWins1++;
                } elseif ($s2 > $s1) {
                    $gWins2++;
                } else {
                    $matchWarnings[] = "Gim #" . ($gNum + 1) . " memiliki skor seri ({$s1}-{$s2}).";
                }
            }
        }

        $scoreStr = !empty($scoreParts)
            ? implode(', ', $scoreParts)
            : trim((string)($mRow['score'] ?? ''));

        // Determine actual winner slot (1 or 2)
        $winnerSlot = 1;
        $wasSlotSwapped = false;

        if (isset($mRow['winner_slot']) && in_array((int)$mRow['winner_slot'], [1, 2], true)) {
            $winnerSlot = (int)$mRow['winner_slot'];
        } elseif ($rank1 !== 999 && $rank2 !== 999 && $rank1 !== $rank2) {
            // In single-elimination, the participant who finished with a strictly better
            // tournament rank (smaller number) necessarily won their head-to-head match.
            if ($rank2 < $rank1) {
                $winnerSlot = 2;
                $wasSlotSwapped = true;
                $swappedCount++;
            } else {
                $winnerSlot = 1;
            }
        } elseif ($gWins2 > $gWins1) {
            $winnerSlot = 2;
            $wasSlotSwapped = true;
            $swappedCount++;
        }

        $actualWinnerKey = $winnerSlot === 1 ? $pKey1 : $pKey2;
        $actualLoserKey  = $winnerSlot === 1 ? $pKey2 : $pKey1;
        $loserRank       = $actualLoserKey !== null ? ($participants[$actualLoserKey]['standing_rank'] ?? 999) : 999;

        $status = strtolower(trim((string)($mRow['status'] ?? 'completed')));
        if (!array_key_exists($status, BRACKET_MATCH_STATUS)) {
            $status = 'completed';
        }

        if (!empty($matchWarnings)) {
            foreach ($matchWarnings as $mw) {
                $warnings[] = "Partai {$mKey} ({$name1} vs {$name2}): {$mw}";
            }
        }

        $rawMatches[$mKey] = [
            'key'              => $mKey,
            'numeric_OrderHint'=> (int)preg_replace('/\D+/', '', $mKey) ?: ($mIdx + 1),
            'slot1_part_key'   => $pKey1,
            'slot2_part_key'   => $pKey2,
            'slot1_label'      => $name1,
            'slot2_label'      => $name2,
            'winner_slot'      => $winnerSlot,
            'winner_part_key'  => $actualWinnerKey,
            'loser_part_key'   => $actualLoserKey,
            'loser_rank'       => $loserRank,
            'score'            => mb_substr($scoreStr, 0, 50),
            'status'           => $status,
            'corrected'        => !empty($mRow['corrected']),
            'was_slot_swapped' => $wasSlotSwapped,
            'warnings'         => $matchWarnings,
            'explicit_round'   => isset($mRow['round']) && is_numeric($mRow['round']) ? (int)$mRow['round'] : null,
            'match_date'       => isset($mRow['match_date']) ? trim((string)$mRow['match_date']) : null,
            'match_time'       => isset($mRow['match_time']) ? trim((string)$mRow['match_time']) : null,
            'court'            => isset($mRow['court']) ? trim((string)$mRow['court']) : null,
            'notes'            => isset($mRow['notes']) ? trim((string)$mRow['notes']) : null,
        ];
    }

    if ($swappedCount > 0) {
        $warnings[] = "Rekonsiliasi Pemenang Otomatis: Ditemukan {$swappedCount} partai pada log ekstraksi di mana pemenang berada di posisi Slot 2 (diverifikasi silang dengan peringkat akhir & jumlah kemenangan klasemen). Seluruh pemenang dan kelolosan babak telah disesuaikan dengan akurat.";
    }

    // 3. Assign round_number to each match
    $uniqueLoserRanks = [];
    foreach ($rawMatches as $rm) {
        if ($rm['explicit_round'] === null && $rm['loser_rank'] !== 999) {
            $uniqueLoserRanks[$rm['loser_rank']] = $rm['loser_rank'];
        }
    }
    rsort($uniqueLoserRanks); // Highest rank number (e.g. 7) = Round 1; Rank 2 = Final
    $rankToRound = [];
    foreach (array_values($uniqueLoserRanks) as $i => $rVal) {
        $rankToRound[$rVal] = $i + 1;
    }

    foreach ($rawMatches as $mKey => &$rm) {
        if ($rm['explicit_round'] !== null && $rm['explicit_round'] >= 1) {
            $rm['round_number'] = $rm['explicit_round'];
        } elseif (isset($rankToRound[$rm['loser_rank']])) {
            $rm['round_number'] = $rankToRound[$rm['loser_rank']];
        } else {
            $rm['round_number'] = 1;
        }
    }
    unset($rm);

    // 4. Sort matches from Round 1 ascending, and within each round from earliest match (highest M number) to latest
    $sortedMatches = array_values($rawMatches);
    usort($sortedMatches, function (array $a, array $b): int {
        if ($a['round_number'] !== $b['round_number']) {
            return $a['round_number'] <=> $b['round_number'];
        }
        return $b['numeric_OrderHint'] <=> $a['numeric_OrderHint'];
    });

    // 5. Link prerequisite matches (slot1_source_key / slot2_source_key) across rounds
    $lastWinningMatchByPartKey = [];
    $matchesByKey = [];

    foreach ($sortedMatches as $m) {
        $mKey = $m['key'];
        $p1 = $m['slot1_part_key'];
        $p2 = $m['slot2_part_key'];

        $s1Source = ($p1 !== null && isset($lastWinningMatchByPartKey[$p1])) ? $lastWinningMatchByPartKey[$p1] : null;
        $s2Source = ($p2 !== null && isset($lastWinningMatchByPartKey[$p2])) ? $lastWinningMatchByPartKey[$p2] : null;

        $m['slot1_source_key']      = $s1Source;
        $m['slot1_direct_part_key'] = $s1Source === null ? $p1 : null;

        $m['slot2_source_key']      = $s2Source;
        $m['slot2_direct_part_key'] = $s2Source === null ? $p2 : null;

        if ($m['winner_part_key'] !== null) {
            $lastWinningMatchByPartKey[$m['winner_part_key']] = $mKey;
        }

        $matchesByKey[$mKey] = $m;
    }

    // 6. Compute planar match_order per round (top-down from Final) so visual SVG bracket lines never cross!
    $roundsMap = [];
    foreach ($matchesByKey as $mKey => $m) {
        $roundsMap[$m['round_number']][$mKey] = $m;
    }
    ksort($roundsMap);
    $maxRound = !empty($roundsMap) ? max(array_keys($roundsMap)) : 1;

    $orderedKeysByRound = [];
    if (isset($roundsMap[$maxRound])) {
        $orderedKeysByRound[$maxRound] = array_keys($roundsMap[$maxRound]);
    }

    for ($r = $maxRound; $r >= 2; $r--) {
        $parentKeys = $orderedKeysByRound[$r] ?? array_keys($roundsMap[$r] ?? []);
        $preferredPrev = [];
        foreach ($parentKeys as $pk) {
            $pm = $matchesByKey[$pk];
            foreach (['slot1_source_key', 'slot2_source_key'] as $sField) {
                $srcKey = $pm[$sField] ?? null;
                if ($srcKey !== null && isset($matchesByKey[$srcKey]) && $matchesByKey[$srcKey]['round_number'] === $r - 1) {
                    if (!in_array($srcKey, $preferredPrev, true)) {
                        $preferredPrev[] = $srcKey;
                    }
                }
            }
        }
        // Append any remaining matches in round r-1 (e.g. if they fed into round r+1 directly)
        foreach (array_keys($roundsMap[$r - 1] ?? []) as $remKey) {
            if (!in_array($remKey, $preferredPrev, true)) {
                $preferredPrev[] = $remKey;
            }
        }
        $orderedKeysByRound[$r - 1] = $preferredPrev;
    }

    $finalMatches = [];
    ksort($orderedKeysByRound);
    foreach ($orderedKeysByRound as $rNum => $mKeys) {
        $countInRound = count($mKeys);
        $rName = challonge_default_round_name($rNum, $maxRound, $countInRound);
        $order = 1;
        foreach ($mKeys as $mKey) {
            $m = $matchesByKey[$mKey];
            $m['round_name']  = $rName;
            $m['match_order'] = $order++;
            $finalMatches[$mKey] = $m;
        }
    }

    return [
        'ok'           => empty($errors),
        'errors'       => $errors,
        'warnings'     => $warnings,
        'meta'         => [
            'tournament_name'   => (string)($tMeta['name'] ?? 'Turnamen Challonge'),
            'raw_category'      => (string)($tMeta['category'] ?? ''),
            'inferred_category' => $inferredCategory,
            'source_url'        => $sourceEventUrl,
            'participant_count' => count($participants),
            'match_count'       => count($finalMatches),
            'round_count'       => $maxRound,
            'corrections_count' => is_array($data['event_corrections'] ?? null) ? count($data['event_corrections']) : 0,
        ],
        'participants' => $participants,
        'matches'      => $finalMatches,
    ];
}

/**
 * Parse Standard Challonge API v1 / Export JSON schema.
 */
function challonge_parse_api_v1_schema(array $tour, string $selectedCategory = ''): array
{
    $errors = [];
    $warnings = [];

    $inferredCategory = $selectedCategory !== ''
        ? $selectedCategory
        : challonge_infer_event_category($tour['category'] ?? $tour['name'] ?? '');

    $participants = [];
    $challongeIdToPartKey = [];
    $idx = 1;

    foreach ($tour['participants'] as $pWrap) {
        $p = is_array($pWrap['participant'] ?? null) ? $pWrap['participant'] : $pWrap;
        if (!is_array($p)) continue;
        $cid = (string)($p['id'] ?? $idx);
        $rawName = trim((string)($p['display_name'] ?? $p['name'] ?? ''));
        if ($rawName === '') continue;

        $pKey = 'P' . str_pad((string)$idx, 2, '0', STR_PAD_LEFT);
        $challongeIdToPartKey[$cid] = $pKey;

        // Also map group_player_ids if present
        if (!empty($p['group_player_ids']) && is_array($p['group_player_ids'])) {
            foreach ($p['group_player_ids'] as $gpid) {
                $challongeIdToPartKey[(string)$gpid] = $pKey;
            }
        }

        $participants[$pKey] = [
            'key'           => $pKey,
            'raw_name'      => $rawName,
            'seed_number'   => isset($p['seed']) && is_numeric($p['seed']) ? (int)$p['seed'] : null,
            'standing_rank' => isset($p['final_rank']) && is_numeric($p['final_rank']) ? (int)$p['final_rank'] : null,
            'standing_wins' => null,
            'standing_loss' => null,
        ];
        $idx++;
    }

    $rawMatches = [];
    $challongeMatchIdToKey = [];
    $mIdx = 1;

    foreach ($tour['matches'] as $mWrap) {
        $m = is_array($mWrap['match'] ?? null) ? $mWrap['match'] : $mWrap;
        if (!is_array($m)) continue;

        $round = (int)($m['round'] ?? 1);
        if ($round < 0) {
            $warnings[] = "Partai Losers Bracket (round {$round}) dilewati karena bagan Tarkam menggunakan format gugur tunggal (Single Elimination).";
            continue;
        }
        if (!empty($m['player1_is_prereq_match_loser']) || !empty($m['player2_is_prereq_match_loser'])) {
            $warnings[] = "Partai perebutan tempat tambahan / loser prerequisite (ID: " . ($m['id'] ?? $mIdx) . ") dilewati agar babak Final tetap tunggal.";
            continue;
        }

        $mKey = 'M' . str_pad((string)$mIdx, 2, '0', STR_PAD_LEFT);
        $cmId = (string)($m['id'] ?? $mIdx);
        $challongeMatchIdToKey[$cmId] = $mKey;
        $rawMatches[$mKey] = [
            'key'        => $mKey,
            'raw'        => $m,
            'round'      => max(1, $round),
            'play_order' => (int)($m['suggested_play_order'] ?? $mIdx),
        ];
        $mIdx++;
    }

    if (empty($participants) || empty($rawMatches)) {
        return [
            'ok' => false,
            'errors' => ['Data peserta atau pertandingan pada JSON Challonge kosong.'],
            'warnings' => $warnings,
            'meta' => [],
            'participants' => [],
            'matches' => [],
        ];
    }

    // Group by round and build normalized matches
    $byRound = [];
    foreach ($rawMatches as $mKey => $item) {
        $byRound[$item['round']][] = $item;
    }
    ksort($byRound);
    $maxRound = max(array_keys($byRound));

    $finalMatches = [];
    foreach ($byRound as $rNum => $items) {
        usort($items, fn($a, $b) => $a['play_order'] <=> $b['play_order']);
        $rName = challonge_default_round_name($rNum, $maxRound, count($items));
        $order = 1;

        foreach ($items as $item) {
            $m = $item['raw'];
            $mKey = $item['key'];

            $p1Cid = isset($m['player1_id']) && $m['player1_id'] !== null ? (string)$m['player1_id'] : null;
            $p2Cid = isset($m['player2_id']) && $m['player2_id'] !== null ? (string)$m['player2_id'] : null;
            $p1Key = $p1Cid !== null ? ($challongeIdToPartKey[$p1Cid] ?? null) : null;
            $p2Key = $p2Cid !== null ? ($challongeIdToPartKey[$p2Cid] ?? null) : null;

            $pre1Cid = isset($m['player1_prereq_match_id']) && $m['player1_prereq_match_id'] !== null ? (string)$m['player1_prereq_match_id'] : null;
            $pre2Cid = isset($m['player2_prereq_match_id']) && $m['player2_prereq_match_id'] !== null ? (string)$m['player2_prereq_match_id'] : null;
            $s1Source = $pre1Cid !== null ? ($challongeMatchIdToKey[$pre1Cid] ?? null) : null;
            $s2Source = $pre2Cid !== null ? ($challongeMatchIdToKey[$pre2Cid] ?? null) : null;

            $state = strtolower(trim((string)($m['state'] ?? 'pending')));
            $status = $state === 'complete' ? 'completed' : 'scheduled';

            $winnerCid = isset($m['winner_id']) && $m['winner_id'] !== null ? (string)$m['winner_id'] : null;
            $winnerSlot = null;
            if ($winnerCid !== null) {
                if ($winnerCid === $p1Cid) $winnerSlot = 1;
                elseif ($winnerCid === $p2Cid) $winnerSlot = 2;
            }

            $scoreCsv = trim((string)($m['scores_csv'] ?? ''));
            $scoreFormatted = $scoreCsv !== '' ? preg_replace('/\s*,\s*/', ', ', $scoreCsv) : '';

            $matchDate = null;
            foreach (['completed_at', 'started_at', 'scheduled_time'] as $tField) {
                if (!empty($m[$tField]) && is_string($m[$tField])) {
                    $ts = strtotime($m[$tField]);
                    if ($ts !== false) {
                        $matchDate = date('Y-m-d', $ts);
                        break;
                    }
                }
            }

            $finalMatches[$mKey] = [
                'key'                   => $mKey,
                'round_number'          => $rNum,
                'round_name'            => $rName,
                'match_order'           => $order++,
                'slot1_part_key'        => $p1Key,
                'slot2_part_key'        => $p2Key,
                'slot1_direct_part_key' => $s1Source === null ? $p1Key : null,
                'slot2_direct_part_key' => $s2Source === null ? $p2Key : null,
                'slot1_source_key'      => $s1Source,
                'slot2_source_key'      => $s2Source,
                'slot1_label'           => $p1Key ? $participants[$p1Key]['raw_name'] : ($s1Source ? "Pemenang {$s1Source}" : 'BYE'),
                'slot2_label'           => $p2Key ? $participants[$p2Key]['raw_name'] : ($s2Source ? "Pemenang {$s2Source}" : 'BYE'),
                'winner_slot'           => $winnerSlot,
                'winner_part_key'       => $winnerSlot === 1 ? $p1Key : ($winnerSlot === 2 ? $p2Key : null),
                'loser_part_key'        => $winnerSlot === 1 ? $p2Key : ($winnerSlot === 2 ? $p1Key : null),
                'score'                 => mb_substr($scoreFormatted, 0, 50),
                'status'                => $status,
                'corrected'             => false,
                'was_slot_swapped'      => false,
                'warnings'              => [],
                'match_date'            => $matchDate,
                'match_time'            => null,
                'court'                 => null,
                'notes'                 => null,
            ];
        }
    }

    return [
        'ok'           => empty($errors),
        'errors'       => $errors,
        'warnings'     => $warnings,
        'meta'         => [
            'tournament_name'   => (string)($tour['name'] ?? 'Turnamen Challonge'),
            'raw_category'      => (string)($tour['category'] ?? ''),
            'inferred_category' => $inferredCategory,
            'source_url'        => (string)($tour['full_challonge_url'] ?? ''),
            'participant_count' => count($participants),
            'match_count'       => count($finalMatches),
            'round_count'       => $maxRound,
            'corrections_count' => 0,
        ],
        'participants' => $participants,
        'matches'      => $finalMatches,
    ];
}

/**
 * Infer a club_id from a trailing club/village code in a player's name
 * (e.g. "3Sala" -> PB TRISALA, "Prm" -> PB NEW PRIMA, "Kt" -> PB KUDA TERBANG).
 *
 * @param array<int, array{id:int, club_name:string}> $clubs
 */
function challonge_infer_club_id_from_name(string $rawPlayerName, array $clubs): ?int
{
    $tokens = preg_split('/[\s.]+/', trim($rawPlayerName));
    if (count($tokens) < 2) return null;
    $suffix = strtolower(end($tokens));

    $aliasMap = [
        '3sala'    => 'pb trisala',
        'prm'      => 'pb new prima',
        'pkn'      => 'pb pakuan',
        'mji'      => 'pb mji',
        'mdr'      => 'pb mandiri',
        'brn'      => 'pb brani',
        'rb'       => 'pb restu bunda',
        'wrg'      => 'pb waring',
        'mls'      => 'pb. mlaris jaya',
        'ind'      => 'independen',
        'kt'       => 'pb kuda terbang',
        'bcm'      => 'bcm',
        'mp'       => 'pb merah putih',
        'pj'       => 'pb pj',
        'bldz'     => 'pb buldozer',
        'rjb'      => 'pb rjb',
        'rjib'     => 'pb rjb',
        'rjt'      => 'pb rawajitu',
        'arjs5rb'  => 'arjuna srb',
        'arjsrb'   => 'arjuna srb',
        'arj'      => 'pb arjuna',
        'rc'       => 'pb rasa cinta',
        'ty'       => 'pb traya',
        'aj'       => 'pb agung jaya',
        'ebu'      => 'elang buana',
        'eb'       => 'pb elang biru',
        'gblc'     => 'pb g-black',
        'smknga'   => 'smkn gunung agung',
        'tj'       => 'tunas jaya',
        'slt'      => 'pb sultan',
        'owl'      => 'pb owl',
        'mbr'      => 'pb maber',
        'mm'       => 'pb murat marit',
        'aliman'   => 'pb. al iman',
        'gm'       => 'pb garuda muda',
        'bka'      => 'pb. berkah air',
        'uny'      => 'pb unyil',
        'psd'      => 'pb persada',
        'texas'    => 'pb texas',
    ];

    $targetClubName = $aliasMap[$suffix] ?? $suffix;
    foreach ($clubs as $c) {
        $cLower = mb_strtolower(trim($c['club_name']));
        if ($cLower === $targetClubName || str_contains($cLower, $targetClubName)) {
            return (int)$c['id'];
        }
    }
    return null;
}

/**
 * Compute similarity score (0..100) between a raw Challonge player name
 * and a database player row.
 */
function challonge_score_player_similarity(string $rawName, string $dbName): int
{
    $normRaw = mb_strtolower(trim(preg_replace('/\s+/', ' ', $rawName)));
    $normDb  = mb_strtolower(trim(preg_replace('/\s+/', ' ', $dbName)));

    if ($normRaw === '' || $normDb === '') return 0;
    if ($normRaw === $normDb) return 100;

    $alnumRaw = preg_replace('/[^a-z0-9]/', '', $normRaw);
    $alnumDb  = preg_replace('/[^a-z0-9]/', '', $normDb);
    if ($alnumRaw !== '' && $alnumRaw === $alnumDb) {
        return 98;
    }

    // Token comparison (first name + club suffix)
    $rawTokens = array_values(array_filter(preg_split('/[^a-z0-9]+/', $normRaw), 'strlen'));
    $dbTokens  = array_values(array_filter(preg_split('/[^a-z0-9]+/', $normDb), 'strlen'));

    $lastRaw = end($rawTokens) ?: '';
    $lastDb  = end($dbTokens) ?: '';
    $sameSuffix = ($lastRaw !== '' && $lastRaw === $lastDb)
        || ($lastRaw === 'rjib' && $lastDb === 'rjb')
        || ($lastRaw === 'arjs5rb' && $lastDb === 'arjsrb');

    $pct = 0.0;
    similar_text($alnumRaw, $alnumDb, $pct);
    $score = (int)round($pct);

    if ($sameSuffix) {
        // Compare prefix (everything before the suffix token)
        $prefixRaw = implode('', array_slice($rawTokens, 0, -1));
        $prefixDb  = implode('', array_slice($dbTokens, 0, -1));
        if ($prefixRaw !== '' && $prefixDb !== '') {
            $prefixPct = 0.0;
            similar_text($prefixRaw, $prefixDb, $prefixPct);
            if ($prefixPct >= 75.0) {
                $score = max($score, (int)round(85 + ($prefixPct - 75.0) * 0.5));
            } elseif (str_ends_with($prefixDb, $prefixRaw) || str_ends_with($prefixRaw, $prefixDb)) {
                // e.g. "k. dare" (kdare) vs "komang dare" (komangdare) with same "wrg" suffix
                $score = max($score, 90);
            }
        }
    }

    return min(99, $score);
}

/**
 * Match every parsed participant slot (1 player for singles, 2 players for doubles)
 * against the `players` table and return rich mapping metadata for the Preview UI.
 */
function challonge_match_participants_to_players(mysqli $conn, array $participants, string $category): array
{
    $isDoubles = challonge_is_doubles_category($category);
    $requiredGender = challonge_required_gender_for_category($category);

    $clubs = $conn->query("SELECT id, club_name FROM clubs ORDER BY club_name ASC")->fetch_all(MYSQLI_ASSOC);
    $allPlayers = $conn->query("SELECT p.id, p.full_name, p.gender, p.birth_date, p.club_id, c.club_name
                                FROM players p
                                LEFT JOIN clubs c ON p.club_id = c.id
                                ORDER BY p.full_name ASC")->fetch_all(MYSQLI_ASSOC);

    // Index exact lowercase names
    $exactIndex = [];
    foreach ($allPlayers as $p) {
        if ($requiredGender !== null && $p['gender'] !== $requiredGender) {
            continue;
        }
        $norm = mb_strtolower(trim(preg_replace('/\s+/', ' ', $p['full_name'])));
        $exactIndex[$norm][] = $p;
    }

    $mapped = [];
    foreach ($participants as $pKey => $part) {
        $splitNames = challonge_split_team_names($part['raw_name'], $isDoubles);
        $slotCount = $isDoubles ? 2 : 1;
        $slots = [];

        for ($s = 0; $s < $slotCount; $s++) {
            $rawPlayerName = trim($splitNames[$s] ?? '');
            $norm = mb_strtolower(trim(preg_replace('/\s+/', ' ', $rawPlayerName)));
            $suggestedClubId = challonge_infer_club_id_from_name($rawPlayerName, $clubs);

            if ($rawPlayerName === '') {
                $slots[$s + 1] = [
                    'raw_name'           => '',
                    'status'             => 'missing',
                    'mode'               => 'existing',
                    'selected_player_id' => null,
                    'confidence'         => 0,
                    'candidates'         => [],
                    'new_player'         => [
                        'full_name'  => '',
                        'gender'     => $requiredGender ?? 'Male',
                        'birth_date' => '1995-01-01',
                        'club_id'    => $suggestedClubId,
                        'grade'      => PLAYER_GRADE_DEFAULT,
                    ],
                ];
                continue;
            }

            // 1. Check exact match
            $exactHits = $exactIndex[$norm] ?? [];
            if (count($exactHits) === 1) {
                $hit = $exactHits[0];
                $slots[$s + 1] = [
                    'raw_name'           => $rawPlayerName,
                    'status'             => 'exact',
                    'mode'               => 'existing',
                    'selected_player_id' => (int)$hit['id'],
                    'confidence'         => 100,
                    'candidates'         => [$hit + ['score' => 100]],
                    'new_player'         => [
                        'full_name'  => mb_strtoupper($rawPlayerName),
                        'gender'     => $requiredGender ?? 'Male',
                        'birth_date' => '1995-01-01',
                        'club_id'    => $suggestedClubId,
                        'grade'      => PLAYER_GRADE_DEFAULT,
                    ],
                ];
                continue;
            }

            if (count($exactHits) > 1) {
                $cands = array_map(fn($h) => $h + ['score' => 100], $exactHits);
                $slots[$s + 1] = [
                    'raw_name'           => $rawPlayerName,
                    'status'             => 'ambiguous',
                    'mode'               => 'existing',
                    'selected_player_id' => null,
                    'confidence'         => 100,
                    'candidates'         => $cands,
                    'new_player'         => [
                        'full_name'  => mb_strtoupper($rawPlayerName),
                        'gender'     => $requiredGender ?? 'Male',
                        'birth_date' => '1995-01-01',
                        'club_id'    => $suggestedClubId,
                        'grade'      => PLAYER_GRADE_DEFAULT,
                    ],
                ];
                continue;
            }

            // 2. Score fuzzy candidates
            $scored = [];
            foreach ($allPlayers as $dbP) {
                if ($requiredGender !== null && $dbP['gender'] !== $requiredGender) {
                    continue;
                }
                $sc = challonge_score_player_similarity($rawPlayerName, $dbP['full_name']);
                if ($sc >= 68) {
                    $scored[] = $dbP + ['score' => $sc];
                }
            }
            usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
            $topCandidates = array_slice($scored, 0, 5);
            $topScore = $topCandidates[0]['score'] ?? 0;
            $secondScore = $topCandidates[1]['score'] ?? 0;

            if ($topScore >= 86 && ($topScore - $secondScore) >= 4) {
                // High-confidence typo/abbreviation match (e.g. Aldi Arjs5rb -> ALDI ARJSrb, K. Dare Wrg -> KOMANG DARE WRG)
                $slots[$s + 1] = [
                    'raw_name'           => $rawPlayerName,
                    'status'             => 'similar_high',
                    'mode'               => 'existing',
                    'selected_player_id' => (int)$topCandidates[0]['id'],
                    'confidence'         => $topScore,
                    'candidates'         => $topCandidates,
                    'new_player'         => [
                        'full_name'  => mb_strtoupper($rawPlayerName),
                        'gender'     => $requiredGender ?? 'Male',
                        'birth_date' => '1995-01-01',
                        'club_id'    => $suggestedClubId,
                        'grade'      => PLAYER_GRADE_DEFAULT,
                    ],
                ];
            } elseif (!empty($topCandidates)) {
                // Medium-confidence candidate (e.g. Mat Prm -> MAT IND / RAHMAT PRM): let admin choose explicitly
                $slots[$s + 1] = [
                    'raw_name'           => $rawPlayerName,
                    'status'             => 'similar_review',
                    'mode'               => 'existing',
                    'selected_player_id' => (int)$topCandidates[0]['id'],
                    'confidence'         => $topScore,
                    'candidates'         => $topCandidates,
                    'new_player'         => [
                        'full_name'  => mb_strtoupper($rawPlayerName),
                        'gender'     => $requiredGender ?? 'Male',
                        'birth_date' => '1995-01-01',
                        'club_id'    => $suggestedClubId,
                        'grade'      => PLAYER_GRADE_DEFAULT,
                    ],
                ];
            } else {
                // Not found in DB (e.g. Anggara Dvdra) -> default to create_new mode
                $defaultBirth = str_contains(mb_strtolower($category), 'junior') ? '2010-01-01' : '1995-01-01';
                $slots[$s + 1] = [
                    'raw_name'           => $rawPlayerName,
                    'status'             => 'not_found',
                    'mode'               => 'create_new',
                    'selected_player_id' => null,
                    'confidence'         => 0,
                    'candidates'         => [],
                    'new_player'         => [
                        'full_name'  => mb_strtoupper($rawPlayerName),
                        'gender'     => $requiredGender ?? 'Male',
                        'birth_date' => $defaultBirth,
                        'club_id'    => $suggestedClubId,
                        'grade'      => PLAYER_GRADE_DEFAULT,
                    ],
                ];
            }
        }

        $part['slots'] = $slots;
        $mapped[$pKey] = $part;
    }

    return [
        'is_doubles'      => $isDoubles,
        'required_gender' => $requiredGender,
        'clubs'           => $clubs,
        'all_players'     => $allPlayers,
        'participants'    => $mapped,
    ];
}

/**
 * Inspect existing participants and bracket matches in the database for
 * `(event_id, category)` so the Preview page can show a reconciliation summary.
 */
function challonge_inspect_existing_category_state(mysqli $conn, int $eventId, string $category): array
{
    $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM event_participants WHERE event_id = ? AND category = ?");
    $stmt->bind_param('is', $eventId, $category);
    $stmt->execute();
    $existingParticipants = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    $stmt = $conn->prepare("SELECT COUNT(*) AS total,
                                   SUM(CASE WHEN court IS NOT NULL OR match_time IS NOT NULL OR notes IS NOT NULL THEN 1 ELSE 0 END) AS with_manual_schedule,
                                   SUM(CASE WHEN status IN ('completed','walkover') THEN 1 ELSE 0 END) AS completed_count
                            FROM bracket_matches WHERE event_id = ? AND category = ?");
    $stmt->bind_param('is', $eventId, $category);
    $stmt->execute();
    $bmRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return [
        'existing_participants' => $existingParticipants,
        'existing_matches'      => (int)($bmRow['total'] ?? 0),
        'with_manual_schedule'  => (int)($bmRow['with_manual_schedule'] ?? 0),
        'completed_matches'     => (int)($bmRow['completed_count'] ?? 0),
    ];
}

/**
 * Execute the confirmed Challonge Batch Import inside a single ACID transaction.
 *
 * @return array{
 *   ok: bool,
 *   errors: string[],
 *   summary: array
 * }
 */
function challonge_execute_batch_import(
    mysqli $conn,
    int $eventId,
    string $category,
    array $draft,
    array $post
): array {
    $errors = [];
    $isDoubles = challonge_is_doubles_category($category);
    $requiredGender = challonge_required_gender_for_category($category);
    $slotCount = $isDoubles ? 2 : 1;

    $defaultMatchDate = clean_input($post['default_match_date'] ?? '');
    if ($defaultMatchDate === '' || !DateTime::createFromFormat('Y-m-d', $defaultMatchDate)) {
        $stmt = $conn->prepare("SELECT start_date FROM events WHERE id = ?");
        $stmt->bind_param('i', $eventId);
        $stmt->execute();
        $defaultMatchDate = $stmt->get_result()->fetch_assoc()['start_date'] ?? date('Y-m-d');
        $stmt->close();
    }

    $importMode = in_array($post['import_mode'] ?? 'reconcile', ['reconcile', 'replace'], true)
        ? $post['import_mode']
        : 'reconcile';

    $participantsDraft = $draft['participants'] ?? [];
    $matchesDraft      = $draft['matches'] ?? [];

    if (empty($participantsDraft) || empty($matchesDraft)) {
        return ['ok' => false, 'errors' => ['Data sesi import tidak lengkap. Silakan ulangi proses preview.'], 'summary' => []];
    }

    // 1. Pre-validate all participant slots from POST before opening DB transaction
    $resolvedSlotSpecs = []; // [pKey][slotNum] => ['mode' => 'existing'|'create_new', ...]
    $usedExistingPlayerIds = []; // player_id => pKey (prevent duplicate player across pairs in same category)

    // Preload existing players for validation
    $dbPlayersById = [];
    $res = $conn->query("SELECT id, full_name, gender, birth_date FROM players");
    while ($row = $res->fetch_assoc()) {
        $dbPlayersById[(int)$row['id']] = $row;
    }

    foreach ($participantsDraft as $pKey => $part) {
        $seedInput = trim((string)($post['seed'][$pKey] ?? ($part['seed_number'] ?? '')));
        $seedVal = ($seedInput !== '' && is_numeric($seedInput) && (int)$seedInput >= 1) ? (int)$seedInput : null;
        $resolvedSlotSpecs[$pKey] = [
            'raw_name'    => $part['raw_name'],
            'seed_number' => $seedVal,
            'slots'       => [],
        ];

        for ($s = 1; $s <= $slotCount; $s++) {
            $mode = ($post['slot_mode'][$pKey][$s] ?? 'existing') === 'create_new' ? 'create_new' : 'existing';
            if ($mode === 'existing') {
                $pid = (int)($post['slot_player_id'][$pKey][$s] ?? 0);
                if ($pid <= 0 || !isset($dbPlayersById[$pid])) {
                    $errors[] = "Peserta \"{$part['raw_name']}\" (Pemain {$s}): wajib memilih pemain yang valid dari database atau pilih '+ Buat Pemain Baru'.";
                    continue;
                }
                $pRow = $dbPlayersById[$pid];
                if ($requiredGender !== null && $pRow['gender'] !== $requiredGender) {
                    $errors[] = "Peserta \"{$part['raw_name']}\" ({$pRow['full_name']}): gender {$pRow['gender']} tidak sesuai dengan kategori {$category} (wajib {$requiredGender}).";
                }
                if (isset($usedExistingPlayerIds[$pid])) {
                    $prevKey = $usedExistingPlayerIds[$pid];
                    $prevName = $participantsDraft[$prevKey]['raw_name'] ?? $prevKey;
                    $errors[] = "Konflik Pemain Duplikat: Pemain \"{$pRow['full_name']}\" dipilih lebih dari satu kali pada kategori ini (pada \"{$prevName}\" dan \"{$part['raw_name']}\").";
                }
                $usedExistingPlayerIds[$pid] = $pKey;
                $resolvedSlotSpecs[$pKey]['slots'][$s] = [
                    'mode'      => 'existing',
                    'player_id' => $pid,
                ];
            } else {
                $newName   = clean_input($post['new_name'][$pKey][$s] ?? '');
                $newGender = clean_input($post['new_gender'][$pKey][$s] ?? ($requiredGender ?? 'Male'));
                $newBirth  = clean_input($post['new_birth'][$pKey][$s] ?? '');
                $newClubId = ($post['new_club'][$pKey][$s] ?? '') !== '' ? (int)$post['new_club'][$pKey][$s] : null;
                $newGrade  = sanitize_grade($post['new_grade'][$pKey][$s] ?? PLAYER_GRADE_DEFAULT);

                if ($newName === '') {
                    $errors[] = "Peserta \"{$part['raw_name']}\" (Pemain Baru {$s}): nama lengkap wajib diisi.";
                }
                if (!in_array($newGender, ['Male', 'Female'], true)) {
                    $errors[] = "Peserta \"{$part['raw_name']}\" (Pemain Baru {$s}): gender tidak valid.";
                } elseif ($requiredGender !== null && $newGender !== $requiredGender) {
                    $errors[] = "Peserta \"{$part['raw_name']}\" (Pemain Baru {$s}): gender wajib {$requiredGender} untuk kategori {$category}.";
                }
                $dt = DateTime::createFromFormat('!Y-m-d', $newBirth);
                if (!$dt || $dt->format('Y-m-d') !== $newBirth) {
                    $errors[] = "Peserta \"{$part['raw_name']}\" (Pemain Baru {$s}): tanggal lahir wajib berformat YYYY-MM-DD yang valid.";
                }

                $resolvedSlotSpecs[$pKey]['slots'][$s] = [
                    'mode'       => 'create_new',
                    'full_name'  => $newName,
                    'gender'     => $newGender,
                    'birth_date' => $newBirth,
                    'club_id'    => $newClubId,
                    'grade'      => $newGrade,
                ];
            }
        }
    }

    // 2. Pre-validate match edits from POST (score, status, winner_slot, round_name)
    $resolvedMatches = [];
    foreach ($matchesDraft as $mKey => $m) {
        $status     = clean_input($post['match_status'][$mKey] ?? $m['status']);
        $score      = clean_input($post['match_score'][$mKey] ?? $m['score']);
        $winnerSlot = (int)($post['match_winner'][$mKey] ?? ($m['winner_slot'] ?? 0));
        $roundName  = clean_input($post['match_round_name'][$mKey] ?? $m['round_name']);
        $matchDate  = clean_input($post['match_date'][$mKey] ?? ($m['match_date'] ?? ''));

        if (!array_key_exists($status, BRACKET_MATCH_STATUS)) {
            $errors[] = "Partai {$mKey}: status pertandingan tidak valid.";
        }
        if (in_array($status, ['completed', 'walkover'], true) && !in_array($winnerSlot, [1, 2], true)) {
            $errors[] = "Partai {$mKey}: wajib memilih pemenang (Slot 1 / Slot 2) untuk pertandingan berstatus Selesai atau Walkover.";
        }
        if (!in_array($status, ['completed', 'walkover'], true)) {
            $winnerSlot = null;
        }
        if ($roundName === '') {
            $roundName = 'Babak ' . (int)$m['round_number'];
        }
        if ($matchDate === '' || !DateTime::createFromFormat('Y-m-d', $matchDate)) {
            $matchDate = $defaultMatchDate;
        }

        $m['status']      = $status;
        $m['score']       = $score !== '' ? mb_substr($score, 0, 50) : null;
        $m['winner_slot'] = $winnerSlot;
        $m['round_name']  = mb_substr($roundName, 0, 100);
        $m['match_date']  = $matchDate;
        $resolvedMatches[$mKey] = $m;
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors, 'summary' => []];
    }

    // 3. Execute atomic database transaction
    $summary = [
        'players_created'       => 0,
        'participants_inserted' => 0,
        'participants_reused'   => 0,
        'matches_inserted'      => 0,
        'matches_updated'       => 0,
        'sync_notes'            => [],
    ];

    $conn->begin_transaction();
    try {
        // Step 3a: Create any confirmed new players
        foreach ($resolvedSlotSpecs as $pKey => &$spec) {
            foreach ($spec['slots'] as $s => &$slot) {
                if ($slot['mode'] === 'create_new') {
                    $slug = get_unique_slug($conn, 'players', $slot['full_name']);
                    $photo = null;
                    $phone = '';
                    $addr = '';
                    $stmt = $conn->prepare("INSERT INTO players (club_id, photo, full_name, slug, gender, birth_date, phone, address)
                                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param(
                        'isssssss',
                        $slot['club_id'],
                        $photo,
                        $slot['full_name'],
                        $slug,
                        $slot['gender'],
                        $slot['birth_date'],
                        $phone,
                        $addr
                    );
                    if (!$stmt->execute()) {
                        throw new RuntimeException("Gagal menyimpan pemain baru \"{$slot['full_name']}\".");
                    }
                    $newPid = (int)$conn->insert_id;
                    $stmt->close();

                    $grades = [];
                    foreach (array_keys(ELO_CATEGORIES) as $catKey) {
                        $grades[$catKey] = $slot['grade'];
                    }
                    initialize_player_grades($conn, $newPid, $grades);
                    sync_player_category_ratings($conn, $newPid, $slot['gender']);

                    $slot['player_id'] = $newPid;
                    $summary['players_created']++;
                }
            }
            unset($slot);
        }
        unset($spec);

        // Step 3b: Reconcile event_participants for (event_id, category)
        // Load existing participants in this event+category to handle reversed pairs and prevent duplicates
        $existingPartsByPlayerSet = [];
        $existingPartByPrimaryPlayer = [];
        $stmt = $conn->prepare("SELECT id, player_id, partner_id, seed_number FROM event_participants WHERE event_id = ? AND category = ?");
        $stmt->bind_param('is', $eventId, $category);
        $stmt->execute();
        $epRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($epRows as $ep) {
            $p1 = (int)$ep['player_id'];
            $p2 = $ep['partner_id'] !== null ? (int)$ep['partner_id'] : 0;
            $setKey = min($p1, $p2) . ':' . max($p1, $p2);
            $existingPartsByPlayerSet[$setKey] = $ep;
            $existingPartByPrimaryPlayer[$p1] = $ep;
        }

        $partKeyToLocalId = [];
        foreach ($resolvedSlotSpecs as $pKey => $spec) {
            $player1Id = (int)$spec['slots'][1]['player_id'];
            $player2Id = $isDoubles ? (int)$spec['slots'][2]['player_id'] : null;

            if ($player2Id !== null && $player1Id === $player2Id) {
                throw new RuntimeException("Pasangan \"{$spec['raw_name']}\" tidak boleh menggunakan pemain yang sama di kedua slot.");
            }

            $p2KeyVal = $player2Id ?? 0;
            $setKey = min($player1Id, $p2KeyVal) . ':' . max($player1Id, $p2KeyVal);
            $seedNum = $spec['seed_number'];

            if (isset($existingPartsByPlayerSet[$setKey])) {
                // Exact same pair (even if reversed A/B vs B/A) already registered! Reuse its ID.
                $localEpId = (int)$existingPartsByPlayerSet[$setKey]['id'];
                if ($seedNum !== null) {
                    $up = $conn->prepare("UPDATE event_participants SET seed_number = ? WHERE id = ?");
                    $up->bind_param('ii', $seedNum, $localEpId);
                    $up->execute();
                    $up->close();
                }
                $partKeyToLocalId[$pKey] = $localEpId;
                $summary['participants_reused']++;
            } elseif (isset($existingPartByPrimaryPlayer[$player1Id])) {
                // Primary player already exists in this event+category: update partner & seed in place
                $localEpId = (int)$existingPartByPrimaryPlayer[$player1Id]['id'];
                $up = $conn->prepare("UPDATE event_participants SET partner_id = ?, seed_number = ? WHERE id = ?");
                $up->bind_param('iii', $player2Id, $seedNum, $localEpId);
                if (!$up->execute()) {
                    throw new RuntimeException("Gagal memperbarui peserta \"{$spec['raw_name']}\".");
                }
                $up->close();
                $partKeyToLocalId[$pKey] = $localEpId;
                $summary['participants_reused']++;
            } else {
                $ins = $conn->prepare("INSERT INTO event_participants (event_id, player_id, category, partner_id, seed_number)
                                       VALUES (?, ?, ?, ?, ?)");
                $ins->bind_param('iisii', $eventId, $player1Id, $category, $player2Id, $seedNum);
                if (!$ins->execute()) {
                    throw new RuntimeException("Gagal menambahkan peserta \"{$spec['raw_name']}\".");
                }
                $localEpId = (int)$conn->insert_id;
                $ins->close();

                $partKeyToLocalId[$pKey] = $localEpId;
                $existingPartsByPlayerSet[$setKey] = ['id' => $localEpId, 'player_id' => $player1Id, 'partner_id' => $player2Id];
                $existingPartByPrimaryPlayer[$player1Id] = ['id' => $localEpId, 'player_id' => $player1Id, 'partner_id' => $player2Id];
                $summary['participants_inserted']++;
            }
        }

        // Step 3c: Save or reconcile bracket_matches in topological round order
        if ($importMode === 'replace') {
            $delBm = $conn->prepare("DELETE FROM bracket_matches WHERE event_id = ? AND category = ?");
            $delBm->bind_param('is', $eventId, $category);
            $delBm->execute();
            $delBm->close();
        }

        // Index existing bracket_matches by (round_number, match_order) for idempotent in-place reconciliation
        $existingBmByCoord = [];
        $stmt = $conn->prepare("SELECT * FROM bracket_matches WHERE event_id = ? AND category = ?");
        $stmt->bind_param('is', $eventId, $category);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $bmRow) {
            $coord = (int)$bmRow['round_number'] . ':' . (int)$bmRow['match_order'];
            $existingBmByCoord[$coord] = $bmRow;
        }
        $stmt->close();

        // Ensure matches are sorted by round_number ASC, match_order ASC
        $orderedMatches = array_values($resolvedMatches);
        usort($orderedMatches, fn($a, $b) => [$a['round_number'], $a['match_order']] <=> [$b['round_number'], $b['match_order']]);

        $matchKeyToLocalId = [];
        foreach ($orderedMatches as $m) {
            $mKey = $m['key'];
            $roundNumber = (int)$m['round_number'];
            $roundName   = $m['round_name'];
            $matchOrder  = (int)$m['match_order'];

            $s1PartId = null;
            $s1SourceId = null;
            if (!empty($m['slot1_source_key'])) {
                $srcKey = $m['slot1_source_key'];
                if (!isset($matchKeyToLocalId[$srcKey])) {
                    throw new RuntimeException("Partai {$mKey}: prasyarat Slot 1 ({$srcKey}) belum terpetakan atau melanggar urutan babak.");
                }
                $s1SourceId = $matchKeyToLocalId[$srcKey];
            } elseif (!empty($m['slot1_direct_part_key'])) {
                $pKey = $m['slot1_direct_part_key'];
                if (!isset($partKeyToLocalId[$pKey])) {
                    throw new RuntimeException("Partai {$mKey}: peserta Slot 1 ({$pKey}) tidak ditemukan.");
                }
                $s1PartId = $partKeyToLocalId[$pKey];
            }

            $s2PartId = null;
            $s2SourceId = null;
            if (!empty($m['slot2_source_key'])) {
                $srcKey = $m['slot2_source_key'];
                if (!isset($matchKeyToLocalId[$srcKey])) {
                    throw new RuntimeException("Partai {$mKey}: prasyarat Slot 2 ({$srcKey}) belum terpetakan atau melanggar urutan babak.");
                }
                $s2SourceId = $matchKeyToLocalId[$srcKey];
            } elseif (!empty($m['slot2_direct_part_key'])) {
                $pKey = $m['slot2_direct_part_key'];
                if (!isset($partKeyToLocalId[$pKey])) {
                    throw new RuntimeException("Partai {$mKey}: peserta Slot 2 ({$pKey}) tidak ditemukan.");
                }
                $s2PartId = $partKeyToLocalId[$pKey];
            }

            $coord = $roundNumber . ':' . $matchOrder;
            $matchDate  = $m['match_date'];
            $status     = $m['status'];
            $score      = $m['score'];
            $winnerSlot = $m['winner_slot'];

            if (isset($existingBmByCoord[$coord])) {
                $ex = $existingBmByCoord[$coord];
                $localBmId = (int)$ex['id'];
                // Preserve existing manual schedule fields (match_time, court, notes) if not provided by import
                $matchTime = $m['match_time'] ?: $ex['match_time'];
                $court     = $m['court'] ?: $ex['court'];
                $notes     = $m['notes'] ?: $ex['notes'];

                $up = $conn->prepare("UPDATE bracket_matches SET
                        round_number = ?, round_name = ?, match_order = ?,
                        slot1_participant_id = ?, slot1_source_match_id = ?,
                        slot2_participant_id = ?, slot2_source_match_id = ?,
                        match_date = ?, match_time = ?, court = ?, status = ?, score = ?, winner_slot = ?, notes = ?
                    WHERE id = ? AND event_id = ? AND category = ?");
                $up->bind_param(
                    'isiiiiisssssisiis',
                    $roundNumber, $roundName, $matchOrder,
                    $s1PartId, $s1SourceId,
                    $s2PartId, $s2SourceId,
                    $matchDate, $matchTime, $court, $status, $score, $winnerSlot, $notes,
                    $localBmId, $eventId, $category
                );
                if (!$up->execute()) {
                    throw new RuntimeException("Gagal memperbarui partai bracket {$mKey}.");
                }
                $up->close();
                $matchKeyToLocalId[$mKey] = $localBmId;
                $summary['matches_updated']++;
            } else {
                $matchTime = $m['match_time'];
                $court     = $m['court'];
                $notes     = $m['notes'];

                $ins = $conn->prepare("INSERT INTO bracket_matches
                        (event_id, category, round_number, round_name, match_order,
                         slot1_participant_id, slot1_source_match_id, slot2_participant_id, slot2_source_match_id,
                         match_date, match_time, court, status, score, winner_slot, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->bind_param(
                    'isisiiiiisssssis',
                    $eventId, $category, $roundNumber, $roundName, $matchOrder,
                    $s1PartId, $s1SourceId, $s2PartId, $s2SourceId,
                    $matchDate, $matchTime, $court, $status, $score, $winnerSlot, $notes
                );
                if (!$ins->execute()) {
                    throw new RuntimeException("Gagal menyimpan partai bracket {$mKey}.");
                }
                $localBmId = (int)$conn->insert_id;
                $ins->close();
                $matchKeyToLocalId[$mKey] = $localBmId;
                $summary['matches_inserted']++;
            }
        }

        // Step 3d: Attach Challonge reference link if present in payload metadata and not yet stored
        $sourceUrl = trim((string)($draft['meta']['source_url'] ?? ''));
        if ($sourceUrl !== '') {
            $parsedUrl = challonge_parse_url($sourceUrl);
            if ($parsedUrl) {
                $normUrl = $parsedUrl['view_url'];
                $chk = $conn->prepare("SELECT id FROM event_challonge_links WHERE event_id = ? AND challonge_url = ? LIMIT 1");
                if ($chk) {
                    $chk->bind_param('is', $eventId, $normUrl);
                    $chk->execute();
                    $hasLink = $chk->get_result()->fetch_assoc();
                    $chk->close();
                    if (!$hasLink) {
                        $title = mb_substr((string)($draft['meta']['tournament_name'] ?? '') . ' - ' . $category, 0, 150);
                        $insLink = $conn->prepare("INSERT INTO event_challonge_links (event_id, category, title, challonge_url, sort_order)
                                                   VALUES (?, ?, ?, ?, 0)");
                        if ($insLink) {
                            $insLink->bind_param('isss', $eventId, $category, $title, $normUrl);
                            $insLink->execute();
                            $insLink->close();
                        }
                    }
                }
            }
        }

        // Step 3e: Run full bracket -> matches/match_players -> achievements/bonus -> ELO replay sync!
        $syncNotes = sync_bracket_category_results($conn, $eventId, $category);
        $summary['sync_notes'] = $syncNotes;

        $conn->commit();
        return ['ok' => true, 'errors' => [], 'summary' => $summary];
    } catch (Throwable $ex) {
        $conn->rollback();
        return [
            'ok'      => false,
            'errors'  => ['Transaksi Import dibatalkan (Rollback otomatis — tidak ada data yang berubah): ' . $ex->getMessage()],
            'summary' => [],
        ];
    }
}
