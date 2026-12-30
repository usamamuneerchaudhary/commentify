# Changelog
## [Unreleased]

## [4.10]

### Security

- With `allow_guests` on, a visitor without an account only finds, links, and previews people who commented in the same thread. Before, they could search every account. The mentions in guest comments you already have follow the same rule.

### Added

- `mentions.scope`. Set it to `commenters` and an @mention only finds people with an approved comment in the same thread. The list, the links, the preview, and `Comment::mentionedUsers()` all follow it. The default, `all`, finds every account, as before.
- The `Commentify::limitMentionsUsing()` callback also receives the page and the thread name, so you can limit mentions to the team behind a page.

### Changed

- `MentionSearch::search()`, `defaultQuery()`, `resolve()`, and `CommentPresenter::preview()` take the page and thread as optional arguments. If you call them yourself while `mentions.scope` is `commenters`, pass both. Without a page they find nobody.

## [4.9]

### Security

- With `require_approval` on, a page that was open before a comment was edited no longer shows the new text while it waits for approval. People who may edit the comment still see it.

### Added

- A package that extends the components can hide waiting comments while `require_approval` is off, by overriding `hidesWaitingComments()`. Commentify Pro 1.3 uses it for comments its spam filter holds.

### Changed

- The comment views ask the component for the replies to show. If you published `comment.blade.php` or `partials/comment-reply.blade.php`, replace `$comment->visibleReplies()` with `$this->visibleReplies()`. The old call keeps working while you use the free package alone.

## [4.8]

### Security

- Livewire 4.4.14 is now the minimum. Livewire 4.3.2 to 4.4.13 let anyone run code on the server through a component with pagination, such as the comments thread ([GHSA-cj62-77f8-5j8p](https://github.com/livewire/livewire/security/advisories/GHSA-cj62-77f8-5j8p)).
- A visitor can no longer read the text of a deleted comment. With `deleted_comments` set to `placeholder`, the browser could ask for the edit form of a comment and get its text back, without signing in. With `hide`, a page opened before the comment was deleted could do the same.
- The Markdown preview needs someone who may comment, follows `max_length` and `enable_markdown_preview`, and has a rate limit. Before, anyone could send it any amount of text and keep the server busy, or use it to find out which names have an account.
- With `require_approval` on, an edited comment waits for approval again. Before, an approved comment could be changed to anything and stayed public. Approving the edit dispatches `CommentApproved` again, so people are notified again when notifications are on.
- The `thread` name of a comments component can no longer be changed from the browser.

### Added

- `CommentifyPlugin::make()->authorize(...)` limits the comments, the reports, and the settings page to some of the users in a Filament panel. Without it, everyone who can open the panel can still use all three.
- `guest_likes_per_ip`, 5 by default. One IP address can leave that many guest likes on a comment. Before, a guest could add as many as they liked by changing their browser name.
- `rate_limit.likes` and `rate_limit.previews`, 30 a minute each by default.
- Comments from guests carry a "Guest" badge, so a guest who types a member's name does not look like that member.

### Changed

- Edits do nothing while `read_only` is on, and have a rate limit of their own with the same numbers as comments.
- `CommentPosting` is dispatched for edits too, so a listener can cancel or approve them. `$event->comment->exists` is true for an edit.
- Markdown stops at 20 levels of nested quotes and lists.
- The emoji picker script is loaded when someone opens the picker, from a fixed version. Before, every page with a comment form loaded whatever version was newest.
- `league/commonmark` 2.10.8 is now the minimum. Commentify used it before without asking for it.

### Fixed

- Two quick presses of Like no longer store the like twice.
- A reply follows the read-only and approval settings another package gives its thread.

If you published the views, copy the changes to `comment.blade.php` and `partials/comment-form.blade.php`.

## [4.7]

### Security

- Editing a comment or replying now saves only the text. Before, a signed-in user could send extra fields from the browser with an edit, such as `is_approved`, and approve their own comment. This affects 3.2 to 4.6, and every version in an app that calls `Model::unguard()`. Reported by Ugur Celik (@ucsurf).

## [4.6]

### Security

- A user's name can no longer run script from the @mention list. The list put the name straight into its click handler. If you published the views, copy `partials/dropdowns/users.blade.php` again.

### Added

- `CommentApproved`, dispatched when a waiting comment is approved, whether in Filament or in your own code. With notifications on, the people a waiting comment would have notified now hear about it once it is approved.
- `rate_limit` and `honeypot` now work. Comments and replies share one limit per user, or per IP address for guests. Published views need `@include('commentify::livewire.partials.honeypot')` in the comment form.
- `max_length` (10,000 characters by default) for comments, replies, and edits.
- `link_rel` adds `nofollow ugc noopener` to links that leave your site.
- `allow_images`. Turn it off to show an image as a link to it.
- `guest_likes`. Turn it off so only signed-in users can like. A guest who presses Like goes to the login page. `CommentPolicy::like()` decides, and a policy of your own without that method keeps working as before.
- `mentions.handle_column` is used for the list, the text it inserts, and the link.
- `deleted_comments`. Set it to `placeholder` to keep the replies to a deleted comment under "This comment was removed." The default still hides both.
- `guest_reports`. Turn it off so only signed-in users can report.
- `Commentify::limitMentionsUsing()` limits who the @mention list finds and links, such as to active accounts.
- `Comment::mentionedUsers()`, so your own listener can tell people they were mentioned.
- Property and relation types on `Comment`, so Larastan understands it in your app.
- `Comment::visibleReplies()`, which leaves out waiting replies while approval is on.

### Changed

- `CommentPosted`, `CommentLiked`, and `CommentReported` are dispatched whether or not `enable_notifications` is on, and `CommentUnliked` is dispatched at all. A listener that should follow the setting has to check it. The package's own listener does.
- `CommentPosting` is dispatched for replies as well as comments, so a listener can cancel either.
- The log-in link sets Laravel's intended address, so people come back to the comments after they log in.
- Reports follow `rate_limit`, with a count of their own. A signed-in user's report no longer stores their IP address and browser.
- @mention search needs `mentions.min_length` characters and an account (or `allow_guests`), and follows the `mentions` throttle settings.
- The Tailwind views use a plain button instead of `<flux:button>`. `livewire/flux` stays a requirement until 5.0, because published views may still use it.

### Fixed

- Deleting a comment no longer posts a half-written comment or reply, or shows "required" errors on every other comment.
- Deleting a reply removes it from the page straight away. The views used the bare comment id as a component key, which Livewire loses, so the first refresh skipped every comment. If you published the views, use `'comment-'.$comment->id` and `'like-'.$comment->id`.
- Opening the replies no longer shows ones that are waiting for approval.
- Links to a comment, such as the one in a notification, now land on it. Nothing on the page had the id they point to.
- @mentions of a name with a space link to that person.
- @mentions inside links, addresses, code, and email addresses are left alone. They used to break the link.
- Opening replies works when Eloquent lazy loading is prevented.
- A deleted comment can no longer be edited, replied to, liked, or reported from a page that was already open.
- Someone banned from commenting can no longer like comments.
- After posting, the writer is told when their comment is waiting for approval, and a report is confirmed on the page.

## [4.5]

### Fixed

- Likes respect `read_only`. The Livewire like action does nothing while comments are read-only, and the like button renders disabled. `Like::commentSetting()` and `Like::likesAreLocked()` are hooks another package can override.

## [4.4]

### Added

- `<x-commentify::thread>` keys the Livewire thread to the record and thread name, so a Filament modal shows the record you opened and two threads on one record stay separate. `CommentsEntry::make()` drops that thread on an edit form or relation manager form.
- With notifications enabled, and Pro not installed, a reply notifies the parent author. A top-level comment notifies the commentable's user when that relation exists. The queued notification waits until the database transaction commits. The mail button is included only when the comment URL is on the application host.

### Changed

- Minimum PHP is 8.3.

## [4.3]

### Added

- Optional lazy loading for the comments component. `commentify.lazy` defaults to `false`, so the thread stays in the first HTML response. A tag can pass `lazy` or `:lazy="false"`. Tailwind and Bootstrap placeholder views and a Filament toggle ship with the flag.
- Optional recursive CTE thread loader. `commentify.tree_loader` defaults to `eager`, and `commentify.max_depth` defaults to `2` (clamped from 0 to 50). A depth of `0` does not preload replies.
- `CommentPosting`, dispatched after the author is associated and before the comment is saved. A listener can cancel the save.
- `CommentUnliked` for unlike actions.
- `MentionSearch` for the default @mention query. `%`, `_`, and `\` in the term are escaped.
- `Comment::forThread()` and `Comment::hasThreadColumn()`. The scope does nothing when the `thread` column is absent.
- `HasLikes::viewerLikeExists()` so a list can mark the current viewer's like without loading every like row.
- `Comment::isEdited()`, which is false unless `commentify_comment_revisions` exists and contains a row for the comment.
- Livewire hooks another package can override: the thread on `mount`, `resolvedThread`, `commentSetting`, read-only and approval checks, the rate-limit maximum, extra validation, mass-assignment attributes, `prepareCommentForCreate`, `beforeCommentCreate`, `orderChildren`, and `resetComposer`.
- Config keys those hooks read: `honeypot`, `rate_limit`, `mentions`, `schema_org`, and `replies_per_page`.
- English and Spanish strings for the loading placeholder, the edited marker, the deleted placeholder, and the honeypot label.
- Slipway as a dev dependency, with a generated GitHub Actions workflow. It validates Composer, audits dependencies, scans for secrets, and runs PHPUnit on PHP 8.3 and 8.4.
- A description on each method in `src`.

### Changed

- `postComment()` stops when `CommentPosting` is cancelled or when `save()` returns false, then clears the composer.

## [4.2] - 2026-09-16

### Added

- A configurable login route for the guest "log in to comment" link.
- `IntegerAuthId`, so likes and reports keep working when the authenticated id is a numeric string.
- A check that `commentify.user_model` is an Eloquent model.

### Fixed

- Guest name and email fields follow `guestCommentsAllowed()`.
- The sort dropdown no longer sits underneath the composer.
- The profile URL key used for mention links.
- CSS framework selection for the published views.

## [4.1] - 2026-09-10

### Fixed

- Guest posting.

## [4.0] - 2026-09-09

### Added

- Guest comments: name, email, avatars, policy, and import columns.
- English and Spanish translations.
- Pinned comments sort first when `pinned_at` exists.
- Comment URLs for notifications.
- A security policy for private vulnerability reports.

## [3.9] - 2026-09-01

### Added

- Markdown composer, with preview and tests.

## [3.8] - 2026-07-07

### Added

- Laravel 13 support.

## [3.7] - 2026-02-19

### Added

- `commentify.user_model` configuration.

## Older tags

Tags `1.0` through `3.6` are on GitHub.
