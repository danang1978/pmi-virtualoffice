// PMI HUMAS AI OFFICE - Core Frontend Utilities
(function () {
  'use strict';

  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const baseUrl = document.querySelector('meta[name="base-url"]')?.getAttribute('content') || '';

  window.PMI = {
    baseUrl,
    csrfToken,

    url(path) {
      const clean = path.startsWith('/') ? path : '/' + path;
      return baseUrl + clean;
    },

    async api(path, options = {}) {
      const headers = Object.assign({
        'X-CSRF-Token': csrfToken,
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      }, options.headers || {});

      let body = options.body;
      if (body && !(body instanceof FormData) && typeof body === 'object') {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(body);
      }

      const res = await fetch(this.url(path), Object.assign({}, options, { headers, body }));
      const data = await res.json().catch(() => ({ success: false, message: 'Respons server tidak valid.' }));
      if (!res.ok && data.success === undefined) {
        data.success = false;
      }
      return data;
    },

    toast(icon, title) {
      if (window.Swal) {
        Swal.fire({
          toast: true,
          position: 'top-end',
          icon,
          title,
          showConfirmButton: false,
          timer: 3200,
          timerProgressBar: true
        });
      } else {
        alert(title);
      }
    },

    async confirmDelete(message = 'Data yang dihapus tidak dapat dikembalikan.') {
      if (!window.Swal) return confirm(message);
      const result = await Swal.fire({
        title: 'Konfirmasi Penghapusan',
        text: message,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#D71920',
        cancelButtonColor: '#64748B',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal'
      });
      return result.isConfirmed;
    },

    copyText(text) {
      navigator.clipboard.writeText(text).then(() => {
        this.toast('success', 'Berhasil disalin ke clipboard');
      });
    }
  };

  // Sidebar Mobile Toggle
  const sidebar = document.getElementById('appSidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const toggleBtn = document.getElementById('sidebarToggleBtn');
  if (toggleBtn && sidebar && backdrop) {
    const close = () => {
      sidebar.classList.remove('open');
      backdrop.classList.remove('open');
    };
    toggleBtn.addEventListener('click', () => {
      sidebar.classList.toggle('open');
      backdrop.classList.toggle('open');
    });
    backdrop.addEventListener('click', close);
  }

  // Light / Dark Mode Toggle
  const themeBtn = document.getElementById('themeToggleBtn');
  const savedTheme = localStorage.getItem('pmi_theme') || document.documentElement.getAttribute('data-bs-theme') || 'light';
  document.documentElement.setAttribute('data-bs-theme', savedTheme);
  if (themeBtn) {
    const updateIcon = (t) => {
      themeBtn.innerHTML = t === 'dark' ? '<i class="fa-solid fa-sun"></i>' : '<i class="fa-solid fa-moon"></i>';
    };
    updateIcon(savedTheme);
    themeBtn.addEventListener('click', () => {
      const next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-bs-theme', next);
      localStorage.setItem('pmi_theme', next);
      updateIcon(next);
      PMI.api('/api/profile/theme', { method: 'POST', body: { theme: next } }).catch(() => {});
    });
  }

  // Global delete form confirmation
  document.addEventListener('submit', async (e) => {
    const form = e.target;
    if (form.matches('[data-confirm-delete]')) {
      e.preventDefault();
      const ok = await PMI.confirmDelete(form.getAttribute('data-confirm-delete') || undefined);
      if (ok) {
        form.removeAttribute('data-confirm-delete');
        form.submit();
      }
    }
  });
})();
