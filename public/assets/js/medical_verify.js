(() => {
  const dialog = document.getElementById('softcopyDialog');
  if (!dialog) return;
  const open = document.getElementById('showSoftcopy');
  const close = document.getElementById('closeSoftcopy');
  const frame = document.getElementById('softcopyFrame');
  const code = document.getElementById('accessCode');
  open.addEventListener('click', () => {
    dialog.showModal(); code.focus();
  });
  close.addEventListener('click', () => dialog.close());
  dialog.addEventListener('close', () => { frame.src = 'about:blank'; code.value = ''; open.focus(); });
})();
