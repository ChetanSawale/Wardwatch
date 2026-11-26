/**
 * WardWatch voice chat — Gemini Live (browser, direct WebSocket).
 *
 * Upgrades the chat panel's #voice-btn into a mic start/stop toggle.
 *
 * Flow (per the official docs — https://aistudio.google.com/docs/live-api/ephemeral-tokens
 * and https://aistudio.google.com/docs/live-api/get-started-websocket):
 *   1. POST /api/chat/voice-token -> {token, expires_at, model}.
 *      The token is a short-lived EPHEMERAL token minted server-side; the
 *      real GEMINI_API_KEY never reaches this file or the browser.
 *   2. Open a WebSocket to the constrained endpoint with the token:
 *      wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta
 *        .GenerativeService.BidiGenerateContentConstrained?access_token=<token>
 *   3. Send a `setup` frame (model + AUDIO response modality + WardWatch
 *      system instruction). The token already locks the model/config
 *      server-side, so the browser cannot reconfigure the session.
 *   4. Mic audio goes out as 16 kHz 16-bit PCM in realtimeInput.audio;
 *      model audio comes back as 24 kHz PCM in serverContent.modelTurn
 *      parts (inlineData) and is played back.
 *   5. Interruption: when the server reports serverContent.interrupted
 *      (or a new input transcription arrives — the user started speaking),
 *      model playback stops immediately.
 *
 * If the token endpoint returns an error (no AI key, minting failed), the
 * error message is shown in the chat panel and no fake session is started.
 * This file has no dependencies and no build step.
 */
(function () {
  'use strict';

  var WS_URL =
    'wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta' +
    '.GenerativeService.BidiGenerateContentConstrained?access_token=';

  var SYSTEM_INSTRUCTION =
    'You are the WardWatch voice assistant, helping Mumbai citizens report ' +
    'civic problems (potholes, garbage, waterlogging, broken streetlights, ' +
    'drainage, footpaths). Speak in the user\'s language — Marathi, Hindi or ' +
    'English. Be short and plain. Ask one question at a time: what the problem ' +
    'is, then where it is (an area or landmark is enough). Never invent details.';

  var state = {
    active: false,
    ws: null,
    stream: null,
    inputCtx: null,
    outputCtx: null,
    processor: null,
    source: null,
    playQueue: [], // Float32Array chunks waiting to play
    playing: null, // currently-playing AudioBufferSourceNode
    nextPlayTime: 0,
    button: null,
    statusEl: null,
  };

  // ------------------------------------------------------------------
  // Small helpers
  // ------------------------------------------------------------------

  function csrfToken() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    if (meta) return meta.getAttribute('content');
    var match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
  }

  function chatLog() {
    return (
      document.querySelector('#chat-messages') ||
      document.querySelector('.chat-messages') ||
      document.querySelector('#chat-log') ||
      document.querySelector('[data-chat-messages]') ||
      null
    );
  }

  function statusEl(button) {
    var el = document.querySelector('#voice-status');
    if (el) return el;
    el = document.createElement('div');
    el.id = 'voice-status';
    el.setAttribute('role', 'status');
    el.style.cssText = 'font-size:0.85em;opacity:0.85;margin-top:4px;';
    button.parentNode.insertBefore(el, button.nextSibling);
    return el;
  }

  function showStatus(text, isError) {
    if (!state.statusEl) return;
    state.statusEl.textContent = text;
    state.statusEl.style.color = isError ? '#b91c1c' : '';
  }

  function appendChatLine(role, text) {
    var log = chatLog();
    if (!log) {
      showStatus((role === 'user' ? 'You: ' : 'WardWatch: ') + text, false);
      return;
    }
    var div = document.createElement('div');
    div.className = 'chat-message chat-message--' + role;
    div.textContent = (role === 'user' ? 'You: ' : 'WardWatch: ') + text;
    log.appendChild(div);
    log.scrollTop = log.scrollHeight;
  }

  function setButton(listening) {
    if (!state.button) return;
    state.button.classList.toggle('is-listening', listening);
    state.button.setAttribute('aria-pressed', listening ? 'true' : 'false');
    state.button.textContent = listening ? 'Stop voice' : 'Voice';
  }

  // ------------------------------------------------------------------
  // Audio helpers (16 kHz PCM in, 24 kHz PCM out — per the Live docs)
  // ------------------------------------------------------------------

  function floatTo16BitPCM(float32) {
    var out = new Int16Array(float32.length);
    for (var i = 0; i < float32.length; i++) {
      var s = Math.max(-1, Math.min(1, float32[i]));
      out[i] = s < 0 ? s * 0x8000 : s * 0x7fff;
    }
    return out;
  }

  function base64FromBytes(bytes) {
    var binary = '';
    var chunk = 0x8000;
    for (var i = 0; i < bytes.length; i += chunk) {
      binary += String.fromCharCode.apply(
        null,
        bytes.subarray(i, i + chunk)
      );
    }
    return btoa(binary);
  }

  function base64ToBytes(b64) {
    var binary = atob(b64);
    var bytes = new Uint8Array(binary.length);
    for (var i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
    return bytes;
  }

  function queuePlayback(int16) {
    // Convert 16-bit PCM (24 kHz) to float and queue it for playback.
    var floats = new Float32Array(int16.length);
    for (var i = 0; i < int16.length; i++) floats[i] = int16[i] / 32768;
    state.playQueue.push(floats);
    schedulePlayback();
  }

  function schedulePlayback() {
    if (!state.outputCtx || state.playQueue.length === 0) return;

    var ctx = state.outputCtx;
    if (state.nextPlayTime < ctx.currentTime) {
      state.nextPlayTime = ctx.currentTime + 0.05;
    }

    while (state.playQueue.length > 0) {
      var floats = state.playQueue.shift();
      var buffer = ctx.createBuffer(1, floats.length, 24000);
      buffer.getChannelData(0).set(floats);
      var source = ctx.createBufferSource();
      source.buffer = buffer;
      source.connect(ctx.destination);
      source.start(state.nextPlayTime);
      state.nextPlayTime += buffer.duration;
      state.playing = source;
      source.onended = function () {
        if (state.playing === source) state.playing = null;
      };
    }
  }

  function stopPlayback() {
    state.playQueue = [];
    if (state.playing) {
      try {
        state.playing.stop();
      } catch (e) {
        /* already stopped */
      }
      state.playing = null;
    }
    if (state.outputCtx) state.nextPlayTime = state.outputCtx.currentTime;
  }

  // ------------------------------------------------------------------
  // Session lifecycle
  // ------------------------------------------------------------------

  function startMic() {
    return navigator.mediaDevices
      .getUserMedia({ audio: true })
      .then(function (stream) {
        state.stream = stream;
        state.inputCtx = new (window.AudioContext ||
          window.webkitAudioContext)({ sampleRate: 16000 });
        var source = state.inputCtx.createMediaStreamSource(stream);
        var processor = state.inputCtx.createScriptProcessor(4096, 1, 1);
        state.source = source;
        state.processor = processor;

        processor.onaudioprocess = function (event) {
          if (!state.ws || state.ws.readyState !== WebSocket.OPEN) return;
          var input = event.inputBuffer.getChannelData(0);
          var pcm = floatTo16BitPCM(input);
          state.ws.send(
            JSON.stringify({
              realtimeInput: {
                audio: {
                  data: base64FromBytes(new Uint8Array(pcm.buffer)),
                  mimeType: 'audio/pcm;rate=16000',
                },
              },
            })
          );
        };

        source.connect(processor);
        processor.connect(state.inputCtx.destination);
      });
  }

  function stopMic() {
    if (state.processor) {
      state.processor.onaudioprocess = null;
      try {
        state.processor.disconnect();
      } catch (e) {
        /* already disconnected */
      }
      state.processor = null;
    }
    if (state.source) {
      try {
        state.source.disconnect();
      } catch (e) {
        /* already disconnected */
      }
      state.source = null;
    }
    if (state.stream) {
      state.stream.getTracks().forEach(function (track) {
        track.stop();
      });
      state.stream = null;
    }
    if (state.inputCtx) {
      state.inputCtx.close().catch(function () {});
      state.inputCtx = null;
    }
  }

  function openSession(token, model) {
    var ws = new WebSocket(WS_URL + encodeURIComponent(token));
    state.ws = ws;

    ws.onopen = function () {
      ws.send(
        JSON.stringify({
          setup: {
            model: 'models/' + model,
            responseModalities: ['AUDIO'],
            systemInstruction: { parts: [{ text: SYSTEM_INSTRUCTION }] },
            inputAudioTranscription: {},
            outputAudioTranscription: {},
          },
        })
      );
      showStatus('Listening… speak now. Tap "Stop voice" to end.', false);
      startMic().catch(function (err) {
        showStatus(
          'Microphone unavailable: ' + (err && err.message ? err.message : err),
          true
        );
        stopSession();
      });
    };

    ws.onmessage = function (event) {
      var msg;
      try {
        msg = JSON.parse(event.data);
      } catch (e) {
        return;
      }

      if (msg.setupComplete) return;

      var serverContent = msg.serverContent;
      if (!serverContent) return;

      // Interruption: the user started speaking — stop model playback now.
      if (serverContent.interrupted) {
        stopPlayback();
        return;
      }

      if (serverContent.inputTranscription) {
        stopPlayback(); // barge-in: user is talking over the model
        appendChatLine('user', serverContent.inputTranscription.text);
      }

      if (serverContent.outputTranscription) {
        appendChatLine('assistant', serverContent.outputTranscription.text);
      }

      var parts = serverContent.modelTurn && serverContent.modelTurn.parts;
      if (parts) {
        parts.forEach(function (part) {
          if (part.inlineData && part.inlineData.data) {
            var bytes = base64ToBytes(part.inlineData.data);
            queuePlayback(new Int16Array(bytes.buffer));
          }
        });
      }

      if (serverContent.turnComplete) {
        // End of one model turn; playback queue drains on its own.
      }
    };

    ws.onerror = function () {
      showStatus('Voice connection error. Please try again.', true);
    };

    ws.onclose = function (event) {
      if (state.active) {
        // The server rotates Live connections every 10–15 minutes
        // (goAway) or the session ended another way.
        var reason =
          event && event.code === 1000
            ? 'Voice session ended.'
            : 'Voice session ended (connection closed). Tap Voice to start again.';
        showStatus(reason, event && event.code !== 1000);
        stopSession();
      }
    };
  }

  function stopSession() {
    state.active = false;
    stopPlayback();
    stopMic();
    if (state.ws) {
      try {
        state.ws.close();
      } catch (e) {
        /* already closed */
      }
      state.ws = null;
    }
    if (state.outputCtx) {
      state.outputCtx.close().catch(function () {});
      state.outputCtx = null;
    }
    setButton(false);
    showStatus('', false);
  }

  function startSession() {
    if (state.active) return;
    state.active = true;
    setButton(true);
    showStatus('Getting a voice token…', false);

    state.outputCtx = new (window.AudioContext ||
      window.webkitAudioContext)({ sampleRate: 24000 });

    fetch('/api/chat/voice-token', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrfToken(),
        'X-Requested-With': 'XMLHttpRequest',
      },
      credentials: 'same-origin',
      body: '{}',
    })
      .then(function (response) {
        return response.json().then(function (data) {
          return { ok: response.ok, status: response.status, data: data };
        });
      })
      .then(function (result) {
        if (!result.ok || !result.data.token) {
          // Honest fallback: show the endpoint's error, start nothing.
          var message =
            (result.data && result.data.error) ||
            'Voice is unavailable right now (HTTP ' + result.status + ').';
          showStatus(message, true);
          stopSession();
          return;
        }
        openSession(result.data.token, result.data.model || 'gemini-3.8-live');
      })
      .catch(function (err) {
        showStatus(
          'Could not reach the voice service: ' +
            (err && err.message ? err.message : err),
          true
        );
        stopSession();
      });
  }

  // ------------------------------------------------------------------
  // Attach to #voice-btn (the chat panel may render after this loads,
  // so poll briefly for the button before giving up).
  // ------------------------------------------------------------------

  function attach() {
    var button = document.getElementById('voice-btn');
    if (!button || button.dataset.geminiLiveBound) return false;
    button.dataset.geminiLiveBound = '1';
    state.button = button;
    state.statusEl = statusEl(button);

    if (!('WebSocket' in window) || !navigator.mediaDevices) {
      button.disabled = true;
      showStatus('Voice is not supported in this browser.', true);
      return true;
    }

    button.addEventListener('click', function () {
      if (state.active) {
        stopSession();
      } else {
        startSession();
      }
    });
    return true;
  }

  function init() {
    if (attach()) return;
    var attempts = 0;
    var timer = setInterval(function () {
      attempts++;
      if (attach() || attempts >= 10) clearInterval(timer);
    }, 500);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
