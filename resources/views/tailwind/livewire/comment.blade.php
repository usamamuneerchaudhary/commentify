<div>
    @if($comment->trashed())
        <article id="comment-{{ $comment->id }}" class="p-6 mb-1 text-base bg-white rounded-lg dark:bg-gray-900">
            <p class="text-gray-500 dark:text-gray-400 italic">{{ __('commentify::commentify.comments.deleted_placeholder') }}</p>
            <div class="flex items-center mt-4 space-x-4">
                @include('commentify::livewire.partials.comment-reply')
            </div>
        </article>
    @elseif($isEditing)
        @include('commentify::livewire.partials.comment-form',[
            'method'=>'editComment',
            'state'=>'editState',
            'inputId'=> 'edit-comment-'.$comment->id,
            'inputLabel'=> __('commentify::commentify.comments.your_reply'),
            'button'=> __('commentify::commentify.comments.edit_comment')
        ])
    @else
        <article id="comment-{{ $comment->id }}" class="p-6 mb-1 text-base bg-white rounded-lg dark:bg-gray-900">
            <footer class="flex justify-between items-center mb-1">
                <div class="flex items-center">
                    <p class="inline-flex items-center mr-3 text-sm text-gray-900 dark:text-white">
                        <img class="mr-2 w-6 h-6 rounded-full" src="{{$comment->authorAvatar()}}" alt="{{$comment->authorName()}}">
                        {{Str::ucfirst($comment->authorName())}}
                        @if(view()->exists('commentify-pro::partials.badges'))
                            @include('commentify-pro::partials.badges', ['comment' => $comment])
                        @elseif($comment->isGuest())
                            <span class="ml-2 rounded bg-gray-100 px-1.5 py-0.5 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-200">{{ __('commentify::commentify.comments.badge_guest') }}</span>
                        @endif
                        @includeIf('commentify-pro::partials.pin-button', ['comment' => $comment])
                    </p>
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        <time pubdate datetime="{{$comment->presenter()->relativeCreatedAt()}}" title="{{$comment->presenter()->relativeCreatedAt()}}">
                            {{$comment->presenter()->relativeCreatedAt()}}
                        </time>
                    </p>
                </div>
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open"
                            class="inline-flex items-center p-2 text-sm font-medium text-center text-gray-400 bg-white rounded-lg hover:bg-gray-100 focus:ring-4 focus:outline-none focus:ring-gray-50 dark:bg-gray-900 dark:hover:bg-gray-700 dark:focus:ring-gray-600"
                            type="button">
                        <svg class="w-5 h-5" aria-hidden="true" fill="currentColor" viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg">
                            <path d="M6 10a2 2 0 11-4 0 2 2 0 014 0zM12 10a2 2 0 11-4 0 2 2 0 014 0zM16 12a2 2 0 100-4 2 2 0 000 4z"></path>
                        </svg>
                    </button>
                    <div x-show="open"
                         x-cloak
                         @click.away="open = false"
                         class="absolute z-10 top-full right-0 mt-1 w-36 bg-white rounded divide-y divide-gray-100 shadow dark:bg-gray-700 dark:divide-gray-600">
                            <ul class="py-1 text-sm text-gray-700 dark:text-gray-200">
                                @can('update',$comment)
                                    <li>
                                        <button wire:click="$toggle('isEditing')" type="button" class="block w-full text-left py-2 px-4 hover:bg-gray-100 dark:hover:bg-gray-600 dark:hover:text-white">
                                            {{ __('commentify::commentify.comments.edit') }}
                                        </button>
                                    </li>
                                @endcan
                                @can('destroy',$comment)
                                    <li>
                                        <button x-on:click="confirmCommentDeletion" x-data="{ confirmCommentDeletion(){ if(window.confirm('{{ __('commentify::commentify.comments.delete_confirm') }}')){ @this.call('deleteComment') } } }" class="block w-full text-left py-2 px-4 hover:bg-gray-100 dark:hover:bg-gray-600 dark:hover:text-white">
                                            {{ __('commentify::commentify.comments.delete') }}
                                        </button>
                                    </li>
                                @endcan
                                @if($this->viewerMayReport())
                                    @php
                                        $isOwnComment = auth()->check() && auth()->id() == $comment->user_id && ! $comment->isGuest();
                                    @endphp
                                    @if(!$isOwnComment)
                                        <li>
                                            <button wire:click="showReportForm" type="button" class="block w-full text-left py-2 px-4 hover:bg-gray-100 dark:hover:bg-gray-600 dark:hover:text-white text-red-600 dark:text-red-400">
                                                {{ __('commentify::commentify.comments.report') }}
                                            </button>
                                        </li>
                                    @endif
                                @endif
                            </ul>
                    </div>
                </div>
            </footer>
            <p class="text-gray-500 dark:text-gray-400">
                {!! $comment->presenter()->replaceUserMentions($comment->presenter()->markdownBody()) !!}
            </p>
            <div class="flex items-center mt-4 space-x-4">
                <livewire:like :$comment :key="'like-'.$comment->id"/>
                @include('commentify::livewire.partials.comment-reply')
            </div>
        </article>
    @endif
    @if ($commentNotice !== '')
        <p class="px-6 pb-4 text-sm text-gray-600 dark:text-gray-400" role="status">{{ $commentNotice }}</p>
    @endif
    @if($isReplying && ! $comment->trashed())
        @include('commentify::livewire.partials.comment-form',[
           'method'=>'postReply',
           'state'=>'replyState',
           'inputId'=> 'reply-comment-'.$comment->id,
           'inputLabel'=> __('commentify::commentify.comments.your_reply'),
           'button'=> __('commentify::commentify.comments.post_reply')
       ])
    @endif
    @if($isReporting && ! $comment->trashed())
        <div class="p-4 mb-4 bg-white rounded-lg dark:bg-gray-900 border border-gray-200 dark:border-gray-700">
            @if($alreadyReported)
                <div class="text-center py-4">
                    <p class="text-gray-700 dark:text-gray-300 mb-4">{{ __('commentify::commentify.comments.already_reported') }}</p>
                    <button
                        type="button"
                        wire:click="closeReportForm"
                        class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-100 focus:ring-4 focus:outline-none focus:ring-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-600 dark:hover:bg-gray-700 dark:focus:ring-gray-700"
                    >
                        {{ __('commentify::commentify.comments.close') }}
                    </button>
                </div>
            @else
                <h3 class="mb-3 text-lg font-semibold text-gray-900 dark:text-white">{{ __('commentify::commentify.comments.report_comment') }}</h3>
                <form wire:submit.prevent="reportComment">
                    <div class="mb-4">
                        <label class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">
                            {{ __('commentify::commentify.comments.report_reason') }}
                        </label>
                        @php
                            $reportReasons = config('commentify.report_reasons', ['spam', 'inappropriate', 'offensive', 'other']);
                        @endphp
                        <div class="space-y-2">
                            @foreach($reportReasons as $reason)
                                <label class="flex items-center p-3 border border-gray-300 rounded-lg cursor-pointer hover:bg-gray-50 dark:border-gray-600 dark:hover:bg-gray-700">
                                    <input
                                        type="radio"
                                        wire:model="reportState.reason"
                                        value="{{ $reason }}"
                                        class="w-4 h-4 text-blue-600 bg-gray-100 border-gray-300 focus:ring-blue-500 dark:focus:ring-blue-600 dark:ring-offset-gray-800 focus:ring-2 dark:bg-gray-700 dark:border-gray-600"
                                    />
                                    <span class="ml-3 text-sm font-medium text-gray-900 dark:text-gray-300">
                                        {{ __('commentify::commentify.comments.report_reason_' . $reason) }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error('reportState.reason')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>
                    @php
                        $hasOtherReason = in_array('other', config('commentify.report_reasons', []));
                    @endphp
                    @if($hasOtherReason)
                        <div class="mb-4" x-show="$wire.reportState.reason === 'other'" x-cloak>
                            <label for="report-additional-details" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">
                                {{ __('commentify::commentify.comments.additional_details') }}
                            </label>
                            <textarea
                                wire:model.blur="reportState.additional_details"
                                id="report-additional-details"
                                rows="3"
                                class="block w-full px-3 py-2 text-sm text-gray-900 bg-gray-50 border border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500 dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500"
                                placeholder="{{ __('commentify::commentify.comments.additional_details_placeholder') }}"
                            ></textarea>
                            @error('reportState.additional_details')
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            wire:click="$set('isReporting', false)"
                            wire:loading.attr="disabled"
                            class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-100 focus:ring-4 focus:outline-none focus:ring-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-600 dark:hover:bg-gray-700 dark:focus:ring-gray-700 disabled:opacity-50"
                        >
                            {{ __('commentify::commentify.comments.cancel') }}
                        </button>
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            class="inline-flex items-center justify-center rounded-lg bg-gray-800 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 focus:outline-none focus:ring-4 focus:ring-gray-300 disabled:opacity-50 dark:bg-white dark:text-gray-900 dark:hover:bg-gray-200 dark:focus:ring-gray-600">
                            <span wire:loading wire:target="reportComment" class="mr-2">
                                @include('commentify::livewire.partials.loader')
                            </span>
                            <span wire:loading.remove wire:target="reportComment">
                                {{ __('commentify::commentify.comments.submit_report') }}
                            </span>
                        </button>
                    </div>
                </form>
            @endif
        </div>
    @endif
    @if($hasReplies)
        <article class="p-1 mb-1 ml-1 lg:ml-12 border-t border-gray-200 dark:border-gray-700 dark:bg-gray-900">
            @foreach($comment->visibleReplies() as $child)
                <livewire:comment :comment="$child" :key="'comment-'.$child->id"/>
            @endforeach
        </article>
    @endif
</div>


