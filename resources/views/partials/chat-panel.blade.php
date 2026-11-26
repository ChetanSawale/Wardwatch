<div class="chat-panel" id="chat-panel"
     data-draft-label="{{ __('Draft report — please confirm before posting:') }}"
     data-confirm-label="{{ __('Confirm & post') }}"
     data-edit-label="{{ __('Edit') }}"
     data-error-label="{{ __('Sorry — something went wrong. Please try again.') }}"
     data-greeting="">
    <div class="chat-head">
        <div>
            <h3>{{ __('WardWatch AI') }}</h3>
            <p>{{ __('Ask in English, हिंदी or मराठी. The bot posts only after you confirm.') }}</p>
        </div>
        <button class="close-btn" id="chat-close" type="button" aria-label="Close">×</button>
    </div>
    <div class="chat-messages" id="chat-messages" aria-live="polite"></div>
    <form id="chat-form" autocomplete="off">
        <div class="chat-input-row">
            <button class="icon-btn" id="voice-btn" type="button" title="{{ __('Voice needs the AI key') }}" data-hint="{{ __('Voice needs the AI key') }}" aria-label="Voice">🎙</button>
            <input id="chat-input" type="text" name="message" placeholder="{{ __('Type your message…') }}" aria-label="{{ __('Type your message…') }}">
            <button class="icon-btn send" type="submit" aria-label="{{ __('Send') }}">➤</button>
        </div>
    </form>
    <div class="chat-note">{{ __('Ask in English, हिंदी or मराठी. The bot posts only after you confirm.') }}</div>
</div>
