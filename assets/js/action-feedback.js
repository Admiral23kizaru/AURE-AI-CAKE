(() => {
  'use strict';

  const popup = () => typeof window.Swal?.fire === 'function' ? window.Swal : null;
  const motion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
    ? { showClass: { popup: '', backdrop: '', icon: '' }, hideClass: { popup: '', backdrop: '', icon: '' } }
    : {};
  let confirming = false;

  async function confirmAction(title, text = '', button = 'Confirm', danger = true) {
    if (confirming) return false;
    confirming = true;
    try {
      const swal = popup();
      if (!swal) return window.confirm(text ? title + '\n\n' + text : title);
      const result = await swal.fire({
        ...motion(), titleText: title, text, icon: danger ? 'warning' : 'question',
        showCancelButton: true, cancelButtonText: 'Go back', confirmButtonText: button,
        focusCancel: true, allowOutsideClick: false, confirmButtonColor: danger ? '#b42318' : '#71309c',
      });
      return result.isConfirmed === true;
    } finally {
      confirming = false;
    }
  }

  function notice(title, text = '', icon = 'success') {
    const swal = popup();
    if (!swal) {
      if (icon !== 'success') window.alert(text ? title + '\n\n' + text : title);
      return Promise.resolve();
    }
    return swal.fire(icon === 'success'
      ? { ...motion(), titleText: title, text, icon, toast: true, position: 'top-end', showConfirmButton: false, timer: 4000 }
      : { ...motion(), titleText: title, text, icon, confirmButtonText: 'OK', confirmButtonColor: '#71309c' });
  }

  window.CakeAlerts = { confirm: confirmAction, notice, available: () => popup() !== null };

  const resubmitting = new WeakSet();
  const awaiting = new WeakSet();
  document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || resubmitting.has(form) || event.defaultPrevented) return;
    const submitter = event.submitter;
    const control = submitter?.hasAttribute('data-action-confirm') ? submitter : form;
    if (!control.hasAttribute('data-action-confirm')) return;

    event.preventDefault();
    if (awaiting.has(form)) return;
    awaiting.add(form);
    const options = control.dataset;
    try {
      if (!await confirmAction(options.actionConfirm, options.actionDetail, options.actionButton, options.actionTone !== 'neutral')) return;
      if (!form.isConnected || (submitter && (submitter.form !== form || submitter.disabled))) return;
      resubmitting.add(form);
      if (submitter) form.requestSubmit(submitter);
      else form.requestSubmit();
    } finally {
      resubmitting.delete(form);
      awaiting.delete(form);
    }
  });

  // Feedback is also visible inline if JavaScript or the CDN is unavailable.
  if (!popup()) return;
  const feedback = document.querySelector('[data-action-feedback].alert-danger, [data-action-feedback].alert-warning')
    || document.querySelector('[data-action-feedback].alert-success');
  const message = feedback?.dataset.actionFeedback || feedback?.textContent.trim();
  if (!message) return;
  if (feedback.classList.contains('alert-success')) notice(message);
  else if (feedback.classList.contains('alert-warning')) notice('Please check this', message, 'warning');
  else notice('Action could not be completed', message, 'error');
})();
