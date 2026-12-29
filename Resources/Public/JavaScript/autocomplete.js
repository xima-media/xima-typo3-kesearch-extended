const PARAMETER = 'tx_ximatypo3kesearchextended_autocomplete';
const CLASS_NAME = 'tx-ximatypo3kesearchextended-autocomplete';
const DEBOUNCE_MILLISECONDS = 200;

class Autocomplete {
  constructor(input, settings, id) {
    this.input = input;
    this.form = input.form;
    this.settings = settings;
    this.minLength = Math.max(1, Number.parseInt(settings.minLength, 10) || 1);
    this.suggestions = [];
    this.options = [];
    this.activeIndex = -1;
    this.timeout = null;
    this.controller = null;

    this.listbox = document.createElement('div');
    this.listbox.id = id;
    this.listbox.className = CLASS_NAME;
    this.listbox.setAttribute('role', 'listbox');
    this.listbox.hidden = true;
    if (input.labels?.[0]?.id) {
      this.listbox.setAttribute('aria-labelledby', input.labels[0].id);
    } else {
      this.listbox.setAttribute('aria-label', settings.labelListbox ?? '');
    }

    this.status = document.createElement('div');
    this.status.className = `${CLASS_NAME}__status`;
    this.status.setAttribute('role', 'status');

    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', id);
    input.setAttribute('autocomplete', 'off');
    input.after(this.listbox, this.status);

    input.addEventListener('input', () => this.scheduleRequest());
    input.addEventListener('keydown', (event) => this.handleKey(event));
    input.addEventListener('blur', () => this.close());
    this.listbox.addEventListener('mousedown', (event) => event.preventDefault());
    this.listbox.addEventListener('click', (event) => {
      const option = event.target.closest('[role="option"]');
      if (option) {
        this.choose(Number(option.dataset.index));
      }
    });
  }

  scheduleRequest() {
    this.cancelRequest();
    this.deactivate();
    const term = this.input.value.trim();
    if (term.length < this.minLength) {
      this.show([]);
      this.status.textContent = '';
      return;
    }
    this.timeout = window.setTimeout(() => this.request(term), DEBOUNCE_MILLISECONDS);
  }

  async request(term) {
    const controller = new AbortController();
    this.controller = controller;
    const url = new URL(this.form.action, window.location.href);
    url.searchParams.set(PARAMETER, term);
    try {
      const response = await fetch(url, {
        signal: controller.signal,
        headers: { Accept: 'application/json' },
      });
      // Without autocomplete the URL answers with the page itself.
      if (!response.ok || !response.headers.get('Content-Type')?.includes('application/json')) {
        this.show([]);
        return;
      }
      const answer = await response.json();
      if (controller === this.controller) {
        this.show(toSuggestions(answer));
        this.announce();
      }
    } catch (error) {
      if (error.name !== 'AbortError') {
        this.show([]);
      }
    }
  }

  show(suggestions) {
    this.suggestions = suggestions;
    this.deactivate();
    this.options = suggestions.map((suggestion, index) => {
      const option = document.createElement('div');
      option.id = `${this.listbox.id}-${index}`;
      option.className = `${CLASS_NAME}__option ${CLASS_NAME}__option--${suggestion.type}`;
      option.setAttribute('role', 'option');
      option.setAttribute('aria-selected', 'false');
      option.dataset.index = String(index);
      option.textContent = suggestion.label;
      if (suggestion.pinned && this.settings.labelPinned) {
        const marker = document.createElement('span');
        marker.className = `${CLASS_NAME}__pinned`;
        marker.textContent = this.settings.labelPinned;
        option.append(' ', marker);
      }
      return option;
    });
    this.listbox.replaceChildren(
      ...this.group((suggestion) => suggestion.pinned, this.settings.labelPinned),
      ...this.group((suggestion) => suggestion.type === 'phrase', this.settings.labelPhrases),
      ...this.group((suggestion) => suggestion.type === 'record' && !suggestion.pinned, this.settings.labelRecords),
    );
    this.setExpanded(suggestions.length > 0 && document.activeElement === this.input);
  }

  group(belongsToGroup, label) {
    const options = this.options.filter((_, index) => belongsToGroup(this.suggestions[index]));
    if (options.length === 0) {
      return [];
    }
    const group = document.createElement('div');
    group.setAttribute('role', 'group');
    group.setAttribute('aria-label', label ?? '');
    group.append(...options);
    return [group];
  }

  announce() {
    const count = this.suggestions.length;
    const label = count === 0 ? this.settings.labelNone : count === 1 ? this.settings.labelOne : this.settings.labelMany;
    this.status.textContent = (label ?? '').replace('%d', String(count));
  }

  handleKey(event) {
    const expanded = !this.listbox.hidden;
    switch (event.key) {
      case 'ArrowDown':
      case 'ArrowUp':
        if (this.suggestions.length === 0) {
          return;
        }
        event.preventDefault();
        if (!expanded) {
          this.setExpanded(true);
        }
        this.activate(this.nextIndex(event.key === 'ArrowDown' ? 1 : -1));
        break;
      case 'Enter':
        if (expanded && this.activeIndex >= 0) {
          event.preventDefault();
          this.choose(this.activeIndex);
        }
        break;
      case 'Escape':
        if (expanded) {
          event.preventDefault();
        }
        this.close();
        break;
      case 'Tab':
        this.close();
        break;
    }
  }

  nextIndex(step) {
    const count = this.suggestions.length;
    if (this.activeIndex < 0) {
      return step > 0 ? 0 : count - 1;
    }
    return (this.activeIndex + step + count) % count;
  }

  activate(index) {
    this.listbox.querySelector('[aria-selected="true"]')?.setAttribute('aria-selected', 'false');
    const option = this.options[index];
    option.setAttribute('aria-selected', 'true');
    option.scrollIntoView({ block: 'nearest' });
    this.input.setAttribute('aria-activedescendant', option.id);
    this.activeIndex = index;
  }

  choose(index) {
    const suggestion = this.suggestions[index];
    this.close();
    if (suggestion.type === 'record') {
      window.location.assign(suggestion.url);
      return;
    }
    this.input.value = suggestion.label;
    this.form.requestSubmit();
  }

  close() {
    this.cancelRequest();
    this.deactivate();
    this.setExpanded(false);
  }

  cancelRequest() {
    window.clearTimeout(this.timeout);
    this.controller?.abort();
  }

  deactivate() {
    this.activeIndex = -1;
    this.input.removeAttribute('aria-activedescendant');
    this.listbox.querySelector('[aria-selected="true"]')?.setAttribute('aria-selected', 'false');
  }

  setExpanded(expanded) {
    if (expanded) {
      this.listbox.style.top = `${this.input.offsetTop + this.input.offsetHeight}px`;
      this.listbox.style.left = `${this.input.offsetLeft}px`;
      this.listbox.style.minWidth = `${this.input.offsetWidth}px`;
    }
    this.listbox.hidden = !expanded;
    this.input.setAttribute('aria-expanded', String(expanded));
  }
}

function toSuggestions(answer) {
  const phrases = (Array.isArray(answer?.phrases) ? answer.phrases : [])
    .filter((phrase) => typeof phrase === 'string')
    .map((phrase) => ({ type: 'phrase', label: phrase }));
  const records = (Array.isArray(answer?.records) ? answer.records : [])
    .filter((record) => typeof record?.title === 'string' && isWebUrl(record.url))
    .map((record) => ({ type: 'record', label: record.title, url: record.url, pinned: record.pinned === true }));
  return [
    ...records.filter((record) => record.pinned),
    ...phrases,
    ...records.filter((record) => !record.pinned),
  ];
}

function isWebUrl(value) {
  if (typeof value !== 'string') {
    return false;
  }
  try {
    return ['http:', 'https:'].includes(new URL(value, window.location.href).protocol);
  } catch {
    return false;
  }
}

const settings = document.querySelector('[data-kesearch-extended-autocomplete]')?.dataset;
if (settings) {
  document.querySelectorAll('form input[name="tx_kesearch_pi1[sword]"]').forEach((input, index) => {
    new Autocomplete(input, settings, `${CLASS_NAME}-${index}`);
  });
}
