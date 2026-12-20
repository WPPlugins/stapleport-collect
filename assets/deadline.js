document.querySelectorAll('[data-stapleport-deadline]').forEach(panel => {
    const close = () => {
        panel.hidden = true;
        panel.nextElementSibling.hidden = false;
    };
    const delay = Number(panel.dataset.stapleportDeadline) * 1000 - Date.now();
    if (delay > 0) window.setTimeout(close, delay);
    else close();
});
