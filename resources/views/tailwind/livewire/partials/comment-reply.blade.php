@if(config('commentify.comment_nesting') === true)
    @if(auth()->check() || config('commentify.allow_guests', false))
        @if($comment->isParent() && ! $comment->trashed())
            <button type="button" wire:click="$toggle('isReplying')"
                    class="flex items-center text-sm text-gray-500 hover:underline dark:text-gray-400">
                <svg aria-hidden="true" class="mr-1 w-4 h-4" fill="none" stroke="currentColor"
                     viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path>
                </svg>
                {{ __('commentify::commentify.comments.reply') }}
            </button>
            <div wire:loading wire:target="$toggle('isReplying')">
                @include('commentify::livewire.partials.loader')
            </div>
        @endif
    @endif
    @if($comment->visibleReplies()->count())
        <button type="button" wire:click="$toggle('hasReplies')"
                class="flex items-center text-sm text-gray-500 hover:underline dark:text-gray-400">
            @if(!$hasReplies)
                {{ __('commentify::commentify.comments.view_replies', ['count' => $comment->visibleReplies()->count()]) }}
            @else
                {{ __('commentify::commentify.comments.hide_replies') }}
            @endif
        </button>
        <div wire:loading wire:target="$toggle('hasReplies')">
            @include('commentify::livewire.partials.loader')
        </div>
    @endif
@endif
