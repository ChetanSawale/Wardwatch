/* WardWatch AI chat panel — vanilla JS.
   POSTs /api/chat/message with {message, thread_id, language}.
   Shows a confirmation card when the reply contains a draft.
   Voice: if the Gemini Live script (js/gemini-live.js) is not loaded,
   the mic button shows a "Voice needs the AI key" hint. */
(function () {
  'use strict';

  var panel = document.getElementById('chat-panel');
  var fab = document.getElementById('chat-fab');
  var closeBtn = document.getElementById('chat-close');
  var form = document.getElementById('chat-form');
  var input = document.getElementById('chat-input');
  var messages = document.getElementById('chat-messages');
  var voiceBtn = document.getElementById('voice-btn');
  if (!panel || !form || !input || !messages) return;

  var csrf = document.querySelector('meta[name="csrf-token"]');
  var csrfToken = csrf ? csrf.getAttribute('content') : '';
  var threadId = null;
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function togglePanel(open) {
    var willOpen = typeof open === 'boolean' ? open : !panel.classList.contains('open');
    panel.classList.toggle('open', willOpen);
    if (willOpen) input.focus();
  }
  if (fab) fab.addEventListener('click', function () { togglePanel(); });
  if (closeBtn) closeBtn.addEventListener('click', function () { togglePanel(false); });

  function scrollDown() {
    messages.scrollTop = messages.scrollHeight;
  }

  function addMsg(text, who) {
    var div = document.createElement('div');
    div.className = 'msg ' + who;
    div.textContent = text;
    messages.appendChild(div);
    scrollDown();
    return div;
  }

  function extractDraft(data) {
    if (!data) return null;
    var d = data.draft || data.draft_report || null;
    if (!d) return null;
    if (typeof d === 'string') return d;
    return d.text || d.body || d.summary || d.title || null;
  }

  function extractReply(data) {
    if (!data) return '';
    return data.reply || data.message || data.response || data.text || '';
  }

  function showDraftCard(draftText) {
    var card = document.createElement('div');
    card.className = 'draft-card';
    var label = document.createElement('p');
    label.textContent = card.getAttribute('data-label') || panel.getAttribute('data-draft-label') || 'Draft report — please confirm before posting:';
    var body = document.createElement('div');
    body.className = 'draft-text';
    body.textContent = draftText;
    var row = document.createElement('div');
    row.className = 'row';
    var confirmBtn = document.createElement('button');
    confirmBtn.type = 'button';
    confirmBtn.className = 'btn btn-lime btn-sm';
    confirmBtn.textContent = panel.getAttribute('data-confirm-label') || 'Confirm & post';
    var editBtn = document.createElement('button');
    editBtn.type = 'button';
    editBtn.className = 'btn btn-ghost btn-sm';
    editBtn.textContent = panel.getAttribute('data-edit-label') || 'Edit';
    row.appendChild(confirmBtn);
    row.appendChild(editBtn);
    card.appendChild(label);
    card.appendChild(body);
    card.appendChild(row);
    messages.appendChild(card);
    scrollDown();
    confirmBtn.addEventListener('click', function () {
      card.remove();
      sendMessage('yes, post it');
    });
    editBtn.addEventListener('click', function () {
      input.value = draftText;
      input.focus();
      card.remove();
    });
  }

  function sendMessage(text) {
    var trimmed = String(text || '').trim();
    if (!trimmed) return;
    addMsg(trimmed, 'user');
    input.value = '';
    var typing = addMsg('…', 'bot typing');
    fetch('/api/chat/message', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrfToken,
        'Accept': 'application/json'
      },
      body: JSON.stringify({
        message: trimmed,
        thread_id: threadId,
        language: document.documentElement.lang || 'en'
      })
    })
      .then(function (res) {
        if (!res.ok) throw new Error('chat failed: ' + res.status);
        return res.json();
      })
      .then(function (data) {
        typing.remove();
        if (data && (data.thread_id || data.threadId)) threadId = data.thread_id || data.threadId;
        var reply = extractReply(data);
        if (reply) addMsg(reply, 'bot');
        var draft = extractDraft(data);
        if (draft) showDraftCard(draft);
        if (!reply && !draft) {
          addMsg(panel.getAttribute('data-error-label') || 'Sorry — something went wrong. Please try again.', 'bot');
        }
      })
      .catch(function () {
        typing.remove();
        addMsg(panel.getAttribute('data-error-label') || 'Sorry — something went wrong. Please try again.', 'bot');
      });
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    sendMessage(input.value);
  });

  /* ---------- Voice button ---------- */
  if (voiceBtn) {
    voiceBtn.addEventListener('click', function () {
      // The Gemini Live integration (js/gemini-live.js, built by the
      // AI-services agent) exposes window.WardWatchLive.startVoice()
      // when it is loaded. Until then, show the fallback hint.
      if (window.WardWatchLive && typeof window.WardWatchLive.startVoice === 'function') {
        window.WardWatchLive.startVoice();
      } else if (typeof window.initGeminiLive === 'function') {
        window.initGeminiLive();
      } else {
        addMsg(voiceBtn.getAttribute('data-hint') || 'Voice needs the AI key', 'system');
        togglePanel(true);
      }
    });
  }

  // Greeting on first open.
  var greeted = false;
  if (fab) {
    fab.addEventListener('click', function () {
      if (!greeted && panel.classList.contains('open')) {
        greeted = true;
        var greeting = panel.getAttribute('data-greeting') || '';
        if (greeting) addMsg(greeting, 'bot');
      }
    });
  }
})();
