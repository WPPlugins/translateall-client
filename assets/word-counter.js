(() => {
  const messages = window.ledtranslateWordMessages;

  const panel = document.getElementById('lt-word-counter');
  if (!panel) return;

  const form = panel.querySelector('form');
  const localeField = panel.querySelector('#lt-word-locale');
  const run = form.querySelector('button');
  const status = panel.querySelector('[role=status]');
  const results = panel.querySelector('.lt-word-results');
  const table = results.querySelector('table');
  const format = new Intl.NumberFormat(document.documentElement.lang || undefined);
  const types = JSON.parse(panel.dataset.types);

  function addRow(section, values, missing = false) {
    const row = section.insertRow();
    const title = document.createElement('th');
    title.scope = 'row';
    title.textContent = values[0];
    row.append(title);
    values.slice(1).forEach((value) => {
      const cell = row.insertCell();
      cell.textContent = typeof value === 'number' ? format.format(value) : value;
    });
    if (missing) row.lastElementChild.dataset.missing = '';
  }

  async function scan(event) {
    event.preventDefault();
    if (run.disabled) return;
    const locale = localeField.value;
    const hasTarget = locale !== 'nl';
    status.textContent = messages.started;
    const body = table.tBodies[0] || table.createTBody();
    const foot = table.tFoot || table.createTFoot();
    body.replaceChildren();
    foot.replaceChildren();
    table.querySelector('[data-missing]').hidden = !hasTarget;
    results.hidden = false;
    run.disabled = localeField.disabled = true;
    const total = { resources: 0, words: 0, missing: 0 };
    let hasError = false;

    for (const [type, label] of Object.entries(types)) {
      const group = { resources: 0, words: 0, missing: 0 };
      try {
        let page = 1;
        do {
          status.textContent = messages.counting + label;
          const reply = await fetch(panel.dataset.endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': panel.dataset.nonce },
            body: JSON.stringify({ type, locale, page }),
          });
          if (!reply.ok) throw new Error(messages.failed);
          const response = await reply.json();
          if (response.next && response.next !== page + 1) throw new Error(messages.pageError);
          for (const key of Object.keys(group)) group[key] += response[key];
          page = response.next;
        } while (page);
        addRow(body, [label, group.resources, group.words, ...(hasTarget ? [group.missing] : [])], hasTarget);
        for (const key of Object.keys(total)) total[key] += group[key];
      } catch {
        hasError = true;
        addRow(body, [label, messages.failedShort, '—', ...(hasTarget ? ['—'] : [])], hasTarget);
      }
    }
    addRow(foot, [hasError ? 'Subtotaal' : 'Totaal', total.resources, total.words, ...(hasTarget ? [total.missing] : [])], hasTarget);
    status.textContent = hasError ? messages.partial : messages.complete;
    run.disabled = localeField.disabled = false;
  }

  form.addEventListener('submit', scan);
  run.addEventListener('click', scan);
  panel.dataset.enhanced = 'true';
})();
