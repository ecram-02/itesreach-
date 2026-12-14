<x-field label="Signature" name="signature" optional hint="Paste plain text or HTML, or load an .html, .htm or .txt file. Styles in HTML files are inlined so the signature renders like the email that recipients receive. Up to 20,000 characters.">
    <textarea id="signature" class="form-textarea @error('signature') is-invalid @enderror" rows="6" wire:model.live.debounce.800ms="signature" maxlength="20000" placeholder="Your name&#10;Your role, ITES&#10;Phone · itesmw.com"></textarea>
</x-field>

<div class="inline" style="gap: 8px; margin-top: 9px; align-items: flex-start;">
    <div style="flex: 1; min-width: 0;">
        <input type="file" class="form-control" wire:model="signatureFile" accept=".html,.htm,.txt,text/html,text/plain">
        @error('signatureFile') <p class="field-error">{{ $message }}</p> @enderror
    </div>
    <button type="button" class="button button-secondary button-small" wire:click="loadSignatureFile" wire:loading.attr="disabled" wire:target="signatureFile,loadSignatureFile">
        <span wire:loading.remove wire:target="loadSignatureFile" class="inline">
            <x-icon name="upload" :size="13" />
            Load file
        </span>
        <span wire:loading wire:target="loadSignatureFile" class="inline">
            <span class="spinner"></span>
            Loading…
        </span>
    </button>
</div>

@if (trim($signature) !== '')
    <div class="signature-preview">
        <div class="signature-preview-head">
            <span class="signature-preview-label">Signature preview</span>
            <span class="badge">{{ \App\Support\EmailBody::looksLikeHtml($signature) ? 'HTML' : 'Plain text' }}</span>
        </div>
        <div class="signature-preview-body">{!! $signaturePreview !!}</div>
    </div>
@endif
