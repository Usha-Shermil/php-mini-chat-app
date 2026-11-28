'use strict';

const view = document.body.dataset.view;
const authPage = view === 'login' || view === 'register';
const byId = (id) => document.getElementById(id);
let csrf;
let currentUser;

function showError(message = '') {
  byId('error').textContent = message;
  byId('error').hidden = !message;
}

async function api(action, body, query = {}) {
  const params = new URLSearchParams({action, ...query});
  const options = body ? {method: 'POST', body, headers: {'X-CSRF-Token': csrf}} : {};
  let response;
  try {
    response = await fetch('api.php?' + params, {cache: 'no-store', ...options});
  } catch {
    throw new Error('Could not reach the chat server. Check your connection and try again.');
  }
  if (!response.headers.get('content-type')?.includes('application/json')) {
    throw new Error('Open the app through a PHP server. See the XAMPP setup in the README.');
  }
  const data = await response.json();
  if (!response.ok) {
    if (!authPage && response.status === 401) location.replace('login.html');
    throw new Error(data.error || 'The request failed. Try again.');
  }
  return data;
}

function setupAuth() {
  const form = byId('auth-form');
  const submit = form.querySelector('[type=submit]');
  const password = byId('password');
  byId('toggle-password').addEventListener('click', (event) => {
    const showing = password.type === 'password';
    password.type = showing ? 'text' : 'password';
    event.currentTarget.textContent = showing ? 'Hide' : 'Show';
    event.currentTarget.setAttribute('aria-label', showing ? 'Hide password' : 'Show password');
  });
  submit.disabled = false;
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (submit.disabled) return;
    submit.disabled = true;
    showError();
    try {
      const file = form.elements.avatar?.files[0];
      if (file && file.size > 524288) throw new Error('Choose a PNG or JPEG up to 512 KB.');
      await api(view, new FormData(form));
      location.replace('chat.html');
    } catch (error) {
      showError(error.message);
      submit.disabled = false;
    }
  });
}

function element(tag, className, text) {
  const node = document.createElement(tag);
  node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
}

function avatar(person, id) {
  if (person.has_avatar) {
    const img = element('img', 'avatar');
    img.alt = '';
    img.src = 'api.php?action=avatar&id=' + id;
    return img;
  }
  const initials = person.name.trim().split(/\s+/u)
    .filter((word, i, words) => i === 0 || i === words.length - 1)
    .map(word => Array.from(word)[0]).join('').toLocaleUpperCase();
  const badge = element('span', 'avatar tone-' + (id % 4), initials);
  badge.setAttribute('aria-hidden', 'true');
  return badge;
}

let members = [];
function renderMembers() {
  const query = byId('search')?.value.trim().toLocaleLowerCase() || '';
  const matches = members.filter(member => member.name.toLocaleLowerCase().includes(query));
  byId('count').textContent = members.length;
  byId('members').replaceChildren(...matches.map(member => {
    const row = element('li', 'person');
    const details = element('div', '');
    details.append(element('strong', '', member.name));
    if (member.id === currentUser) details.append(element('span', 'you', 'You'));
    row.append(avatar(member, member.id), details);
    return row;
  }));
  byId('no-members').hidden = matches.length > 0 || !query;
}

let cursor = null;
const dateFormat = new Intl.DateTimeFormat(undefined, {month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit'});
function appendMessages(messages) {
  const timeline = byId('timeline');
  const follow = cursor === null || timeline.scrollHeight - timeline.scrollTop - timeline.clientHeight < 80;
  for (const message of messages) {
    const row = element('article', 'message');
    const content = element('div', 'message-content');
    const meta = element('div', 'message-meta');
    const date = new Date(message.sent_at * 1000);
    const timestamp = element('time', '', dateFormat.format(date));
    timestamp.dateTime = date.toISOString();
    meta.append(element('strong', '', message.name));
    if (message.user_id === currentUser) meta.append(element('span', 'you', 'You'));
    meta.append(timestamp);
    content.append(meta, element('p', 'message-text', message.body));
    row.append(avatar(message, message.user_id), content);
    byId('messages').append(row);
    cursor = message.id;
  }
  cursor ??= 0;
  byId('empty').hidden = cursor > 0;
  if (follow) timeline.scrollTop = timeline.scrollHeight;
}

let timer;
let syncing = false;
async function sync() {
  if (syncing) return;
  clearTimeout(timer);
  syncing = true;
  let delay = 2500;
  try {
    const query = cursor === null ? {} : {after: cursor};
    const data = await api(view, null, query);
    if (JSON.stringify(data.members) !== JSON.stringify(members) || byId('count').textContent === '…') {
      members = data.members;
      renderMembers();
    }
    if (view === 'room') {
      if (cursor !== null && data.messages.length === 50) delay = 0;
      appendMessages(data.messages);
    }
    byId('connection').textContent = '';
  } catch (error) {
    byId('connection').textContent = error.message + ' Reconnecting…';
    delay = 5000;
  } finally {
    syncing = false;
    timer = setTimeout(sync, delay);
  }
}

function setupComposer() {
  const form = byId('composer');
  const input = byId('message');
  const send = byId('send');
  let pending;
  let sending = false;
  const update = () => { send.disabled = sending || !input.value.trim(); };
  input.addEventListener('input', update);
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const draft = input.value;
    const body = draft.trim();
    if (!body || sending) return;
    sending = true;
    update();
    showError();
    try {
      // Reuse the key when retrying a draft after a lost response.
      if (pending?.body !== body) {
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        pending = {body, key: Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('')};
      }
      await api('send', new URLSearchParams(pending));
      if (input.value === draft) input.value = '';
      pending = null;
      await sync();
    } catch (error) {
      showError(error.message);
    } finally {
      sending = false;
      update();
    }
  });
}

async function start() {
  try {
    if (location.protocol === 'file:') {
      throw new Error('Open this page through XAMPP or the PHP development server. Setup steps are in the README.');
    }
    const session = await api('session');
    currentUser = session.user;
    csrf = session.csrf;
    if (authPage && currentUser) return location.replace('chat.html');
    if (!authPage && !currentUser) return location.replace('login.html');
    if (authPage) return setupAuth();
    byId('logout').addEventListener('click', async (event) => {
      const button = event.currentTarget;
      button.disabled = true;
      try {
        await api('logout', new URLSearchParams());
        location.replace('login.html');
      } catch (error) {
        showError(error.message);
        button.disabled = false;
      }
    });
    if (view === 'room') setupComposer();
    byId('search')?.addEventListener('input', renderMembers);
    await sync();
  } catch (error) {
    showError(error.message);
  }
}

// Recheck authentication when the browser restores a page after logout.
window.addEventListener('pageshow', (event) => { if (event.persisted) location.reload(); });
start();
