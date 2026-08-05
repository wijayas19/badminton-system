/**
 * assets/js/script.js
 * Global front-end behaviors for the Badminton Player Database System.
 */

document.addEventListener('DOMContentLoaded', function () {

    /* ---------- Mobile sidebar toggle ---------- */
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('appSidebar');
    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', function () {
            sidebar.classList.toggle('show');
        });
        document.addEventListener('click', function (e) {
            if (window.innerWidth < 992 &&
                sidebar.classList.contains('show') &&
                !sidebar.contains(e.target) &&
                !sidebarToggle.contains(e.target)) {
                sidebar.classList.remove('show');
            }
        });
    }

    /* ---------- Photo preview on file input change ---------- */
    const photoInput = document.getElementById('photoInput');
    const photoPreview = document.getElementById('photoPreview');
    if (photoInput && photoPreview) {
        photoInput.addEventListener('change', function () {
            const file = this.files[0];
            if (!file) return;

            const allowed = ['image/jpeg', 'image/png'];
            if (!allowed.includes(file.type)) {
                alert('Only JPG, JPEG, and PNG files are allowed.');
                this.value = '';
                return;
            }
            if (file.size > 2 * 1024 * 1024) {
                alert('Image size must not exceed 2MB.');
                this.value = '';
                return;
            }

            const reader = new FileReader();
            reader.onload = e => { photoPreview.src = e.target.result; };
            reader.readAsDataURL(file);
        });
    }

    /* ---------- Delete confirmation modal trigger ---------- */
    document.querySelectorAll('.btn-delete').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const form = document.getElementById(this.dataset.formId);
            const name = this.dataset.name || 'this item';
            document.getElementById('deleteItemName').textContent = name;
            document.getElementById('confirmDeleteBtn').onclick = function () {
                form.submit();
            };
            const modal = new bootstrap.Modal(document.getElementById('deleteModal'));
            modal.show();
        });
    });

    /* ---------- Bootstrap client-side validation ---------- */
    document.querySelectorAll('.needs-validation').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        }, false);
    });

    /* ---------- Auto-dismiss alerts after 5s ---------- */
    document.querySelectorAll('.alert').forEach(function (alertEl) {
        setTimeout(function () {
            const alert = bootstrap.Alert.getOrCreateInstance(alertEl);
            alert.close();
        }, 5000);
    });

});
