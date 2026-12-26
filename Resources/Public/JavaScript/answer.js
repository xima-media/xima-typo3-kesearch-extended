const PARAMETER = 'tx_ximatypo3kesearchextended_answer';
const CLASS_NAME = 'tx-ximatypo3kesearchextended-answer';

class Answer {
  constructor(input, labels) {
    this.input = input;
    this.form = input.form;
    this.labels = labels;
    this.isAsking = false;
    this.sourceUrls = new Set();

    this.panel = document.createElement('section');
    this.panel.className = CLASS_NAME;

    const heading = document.createElement('p');
    heading.id = `${CLASS_NAME}-heading`;
    heading.className = `${CLASS_NAME}__heading`;
    heading.textContent = labels.labelHeading ?? '';
    this.panel.setAttribute('aria-labelledby', heading.id);

    this.button = document.createElement('button');
    this.button.type = 'button';
    this.button.className = `${CLASS_NAME}__ask`;
    this.button.textContent = labels.labelAsk ?? '';
    this.button.addEventListener('click', () => this.ask());

    this.text = document.createElement('div');
    this.text.className = `${CLASS_NAME}__text`;
    this.text.setAttribute('aria-live', 'polite');
    this.text.setAttribute('aria-busy', 'false');

    this.sources = document.createElement('div');
    this.sources.className = `${CLASS_NAME}__sources`;
    this.sources.hidden = true;

    this.status = document.createElement('p');
    this.status.className = `${CLASS_NAME}__status`;
    this.status.setAttribute('role', 'status');

    this.panel.append(heading, this.button, this.status, this.text, this.sources);
    this.form.after(this.panel);
  }

  async ask() {
    if (this.isAsking) {
      return;
    }
    this.isAsking = true;
    this.button.setAttribute('aria-disabled', 'true');
    this.reset();
    this.setStatus(this.labels.labelWriting);
    this.text.setAttribute('aria-busy', 'true');
    try {
      const response = await fetch(new URL(this.form.action, window.location.href), {
        method: 'POST',
        body: new URLSearchParams({ [PARAMETER]: this.input.value }),
        mode: 'same-origin',
        headers: { Accept: 'text/event-stream, application/json' },
      });
      const type = response.headers.get('Content-Type') ?? '';
      if (type.startsWith('text/event-stream') && response.ok) {
        await this.read(response);
      } else if (type.startsWith('application/json')) {
        this.refuse((await response.json())?.refusal);
      } else {
        // Without answers the URL answers with the page itself.
        this.refuse('failed');
      }
    } catch {
      this.refuse('failed');
    } finally {
      this.text.setAttribute('aria-busy', 'false');
      this.button.removeAttribute('aria-disabled');
      this.isAsking = false;
    }
  }

  async read(response) {
    const reader = response.body.pipeThrough(new TextDecoderStream()).getReader();
    let buffer = '';
    for (;;) {
      const { value, done } = await reader.read();
      if (done) {
        this.refuse('failed');
        return;
      }
      buffer = (buffer + value).replaceAll('\r\n', '\n');
      let end;
      while ((end = buffer.indexOf('\n\n')) >= 0) {
        const event = parseEvent(buffer.slice(0, end));
        buffer = buffer.slice(end + 2);
        if (event && this.handle(event)) {
          await reader.cancel();
          return;
        }
      }
    }
  }

  // Returns whether the answer has ended.
  handle({ name, data }) {
    switch (name) {
      case 'sources':
        this.showSources(Array.isArray(data) ? data : []);
        return false;
      case 'text':
        if (typeof data === 'string') {
          this.appendText(data);
        }
        return false;
      case 'done':
        this.setStatus(this.labels.labelDone);
        return true;
      case 'error':
        this.refuse(data?.refusal);
        return true;
      default:
        return false;
    }
  }

  showSources(sources) {
    const list = document.createElement('ol');
    for (const source of sources) {
      if (typeof source?.title !== 'string' || !isWebUrl(source.url)) {
        continue;
      }
      const link = document.createElement('a');
      link.href = source.url;
      link.textContent = source.title;
      const item = document.createElement('li');
      item.append(link);
      list.append(item);
      this.sourceUrls.add(link.href);
    }
    const heading = document.createElement('p');
    heading.className = `${CLASS_NAME}__sources-heading`;
    heading.textContent = this.labels.labelSources ?? '';
    this.sources.replaceChildren(heading, list);
    this.sources.hidden = list.childElementCount === 0;
  }

  // The server sends escaped text with links to the sources only. The answer is
  // still rebuilt from text and those links, so no other markup can get in.
  appendText(html) {
    const template = document.createElement('template');
    template.innerHTML = html;
    for (const node of template.content.childNodes) {
      const url = node instanceof HTMLAnchorElement ? toAbsoluteUrl(node.getAttribute('href')) : '';
      if (this.sourceUrls.has(url)) {
        const link = document.createElement('a');
        link.href = url;
        link.textContent = node.textContent;
        this.text.append(link);
      } else {
        this.text.append(node.textContent);
      }
    }
  }

  refuse(refusal) {
    this.reset();
    const labels = {
      noQuestion: this.labels.labelNoQuestion,
      questionTooLong: this.labels.labelQuestionTooLong,
      limitReached: this.labels.labelLimitReached,
      noSources: this.labels.labelNoSources,
    };
    this.setStatus(labels[refusal] ?? this.labels.labelFailed, true);
  }

  reset() {
    if (this.text.contains(document.activeElement) || this.sources.contains(document.activeElement)) {
      this.button.focus();
    }
    this.text.replaceChildren();
    this.sources.replaceChildren();
    this.sources.hidden = true;
    this.sourceUrls.clear();
  }

  setStatus(text, isError = false) {
    this.status.textContent = text ?? '';
    this.status.classList.toggle(`${CLASS_NAME}__status--error`, isError);
  }
}

function parseEvent(block) {
  let name = 'message';
  const data = [];
  for (const line of block.split('\n')) {
    if (line.startsWith('event:')) {
      name = line.slice(6).trim();
    } else if (line.startsWith('data:')) {
      data.push(line.slice(5).replace(/^ /, ''));
    }
  }
  try {
    return { name, data: JSON.parse(data.join('\n')) };
  } catch {
    return null;
  }
}

function toAbsoluteUrl(value) {
  try {
    return new URL(value ?? '', window.location.href).href;
  } catch {
    return '';
  }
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

const labels = document.querySelector('[data-kesearch-extended-answer]')?.dataset;
const input = [...document.querySelectorAll('form input[name="tx_kesearch_pi1[sword]"]')].find(
  (field) =>
    field.value.trim() !== '' &&
    !field.closest('[inert], [aria-hidden="true"]') &&
    field.getClientRects().length > 0 &&
    getComputedStyle(field).visibility === 'visible' &&
    new URL(field.form.action, window.location.href).origin === window.location.origin,
);
if (labels && input) {
  new Answer(input, labels);
}
