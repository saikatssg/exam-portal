// Client-side UI helpers for NIELIT Exam Portal
document.addEventListener('DOMContentLoaded', () => {
  // Confirm critical actions
  document.querySelectorAll('[data-confirm]').forEach((el) => {
    el.addEventListener('click', (e) => {
      const msg = el.getAttribute('data-confirm') || 'Are you sure?';
      if (!window.confirm(msg)) {
        e.preventDefault();
      }
    });
  });

  // Select-all checkbox helper
  const selectAll = document.getElementById('selectAllRows');
  if (selectAll) {
    selectAll.addEventListener('change', () => {
      document.querySelectorAll('.row-check:not(:disabled)').forEach((cb) => {
        cb.checked = selectAll.checked;
      });
    });
  }
});
