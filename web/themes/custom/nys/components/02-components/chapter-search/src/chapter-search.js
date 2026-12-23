((Drupal, once) => {
  const normalize = (value) => value.trim().toLocaleLowerCase();
  const letterOf = (item) => item.dataset.abbr.charAt(0).toUpperCase();

  const comparators = {
    abbreviation: (a, b) => a.dataset.abbr.localeCompare(b.dataset.abbr),
    name: (a, b) => a.dataset.name.localeCompare(b.dataset.name, undefined, { sensitivity: 'base' }),
  };

  function scrollTo(e) {
    const targetId = e.target.getAttribute('href');
    if (!targetId || targetId === '#') return;
    const targetElement = document.querySelector(targetId);
    if (targetElement) {
      e.preventDefault();
      targetElement.scrollIntoView({ behavior: 'smooth' });
    }
  }

  /**
   * Wires a chapter search form to the list, alpha nav and count it controls.
   *
   * @param {HTMLFormElement} form The chapter search form.
   */
  function init(form) {
    const list = document.getElementById(form.dataset.list);
    if (!list) {
      return;
    }
    const nav = document.getElementById(form.dataset.nav);
    const count = document.getElementById(form.dataset.count);
    const prefix = form.dataset.jumpPrefix;
    const items = Array.from(list.children);
    const reset = form.querySelector('button[type=reset]');

    // The server renders one back link per letter, in the first item for that
    // letter. Keep them so they can move with the jump target.
    const backLinks = new Map();
    list.querySelectorAll('[data-jump-back]').forEach((link) => {
      backLinks.set(link.dataset.jumpBack, link);
    });
    const letterLinks = nav ? Array.from(nav.querySelectorAll('[data-letter]')) : [];
    letterLinks.forEach((link) => {
      link.addEventListener('click', scrollTo);
    });

    function update(term, sort) {
      // Show clear button
      reset.toggleAttribute('hidden', !term);
      reset.classList.toggle('visually-hidden', !term);
      const query = normalize(term);
      const sorted = items.slice().sort(comparators[sort] || comparators.abbreviation);
      // First visible item for each letter of the abbreviation, in display
      // order. Jump targets always follow the abbreviation, whatever the sort.
      const targets = new Map();

      sorted.forEach((item) => {
        const match = !query ||
          normalize(item.dataset.abbr).includes(query) ||
          normalize(item.dataset.name).includes(query);
        item.toggleAttribute('hidden', !match);
        item.removeAttribute('id');
        if (match && !targets.has(letterOf(item))) {
          targets.set(letterOf(item), item);
        }
      });

      // Re-order the DOM, not just the visual order, so tab and reading order
      // match what is on screen.
      list.append(...sorted);

      backLinks.forEach((link, letter) => {
        const target = targets.get(letter);
        if (target) {
          target.setAttribute('id', `${prefix}${letter.toLowerCase()}`);
          target.prepend(link);
        } else {
          link.remove();
        }
      });

      letterLinks.forEach((link) => {
        const { letter } = link.dataset;
        if (targets.has(letter)) {
          link.setAttribute('href', `#${prefix}${letter.toLowerCase()}`);
          link.removeAttribute('aria-disabled');
        } else {
          link.removeAttribute('href');
          link.setAttribute('aria-disabled', 'true');
        }
      });

      if (count) {
        const visible = sorted.filter((item) => !item.hidden).length;
        count.textContent = Drupal.formatPlural(visible, 'Showing 1 Chapter', 'Showing @count Chapters');
      }
    }

    form.addEventListener('submit', (event) => {
      event.preventDefault();
      update(form.elements.term.value, form.elements.sort.value);
    });

    // Fires before the fields are reset, so pass the defaults.
    form.addEventListener('reset', () => {
      update('', 'abbreviation');
    });

    form.removeAttribute('hidden');
  }

  Drupal.behaviors.nysChapterSearch = {
    attach(context) {
      once('nysChapterSearch', '[data-chapter-search]', context).forEach(init);
    },
  };
})(Drupal, once);
