((Drupal, once) => {
  function init(button) {
    const text = document.getElementById(button.dataset.entry);
    const label = button.querySelector('.c-text-button__label');
    const labelText = label.textContent;
    button.removeAttribute('hidden');
    button.classList.remove('visually-hidden');
    button.addEventListener('click', async () => {
      const contents = text.innerText;
      await navigator.clipboard.writeText(contents);
      label.textContent = 'Copied!';
      setTimeout(() => {
        label.textContent = labelText;
      }, 2000);
    });
  }

  Drupal.behaviors.nysChapterSearch = {
    attach(context) {
      once('nysEntry', '[data-entry]', context).forEach(init);
    },
  };
})(Drupal, once);
