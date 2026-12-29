@if ($this->commentSetting('honeypot', true))
    <div aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden">
        <label for="{{ $inputId }}-website">{{ __('commentify::commentify.comments.honeypot_website') }}</label>
        <input type="text" id="{{ $inputId }}-website" wire:model="commentifyTrap" tabindex="-1" autocomplete="off">
    </div>
@endif
