<?php

use Usamamuneerchaudhary\Commentify\Models\User;

return [
    'users_route_prefix' => 'users', // path prefix for profile links when user_profile_route is unset
    'users_route_key' => 'name', // attribute used in the profile path: 'name' (default) or 'id'
    'user_profile_route' => null, // optional named route (e.g. 'users.show'); preferred over prefix + key
    'user_model' => User::class, // set to App\Models\User::class to use your app's User model for avatars
    'pagination_count' => 10,
    'lazy' => false, // true renders a placeholder until the section enters the viewport
    'tree_loader' => 'eager', // eager (default) or cte (one recursive query; MySQL 8+, MariaDB 10.2+, PostgreSQL, SQLite, SQL Server)
    'max_depth' => 2, // reply levels loaded under each top-level comment
    'css_framework' => 'tailwind', // Options: 'tailwind' or 'bootstrap' (also sets Livewire pagination theme)
    'comment_nesting' => true, // set to false if you don't want to allow nesting of comments
    'read_only' => false, // set to true if you want to make comments read only
    'default_sort' => 'newest', // newest, oldest, most_liked, most_replied
    'enable_sorting' => true, // set to false to disable sorting functionality
    'deleted_comments' => 'hide', // hide (default) hides the replies too. placeholder keeps them under "This comment was removed."
    'enable_reporting' => true, // set to false to disable comment reporting
    'guest_reports' => true, // set to false so only signed-in users can report. A guest report stores their IP address and browser
    'report_reasons' => ['spam', 'inappropriate', 'offensive', 'other'], // predefined report reasons (optional, currently using free text)
    'theme' => 'auto', // light, dark, auto - controls theme mode for comment components
    'enable_emoji_picker' => true, // set to false to disable emoji picker
    'enable_markdown_toolbar' => true, // set to false to hide the markdown formatting toolbar
    'enable_markdown_preview' => true, // set to false to hide Write/Preview tabs
    'enable_notifications' => false, // set to true to enable notifications for comment events
    'notification_channels' => ['database'], // available: database, mail, broadcast
    'require_approval' => false, // set to true to require manual approval for comments before they appear on frontend
    'allow_guests' => false, // set to true to allow name + email commenting without an account
    'login_route' => 'login', // named route for the login link; leave empty or unset if the route does not exist
    'guest' => [
        'require_email' => true,
        'show_gravatar' => true,
    ],
    'guest_likes' => true, // set to false so only signed-in users can like. A guest like stores their IP address and browser
    'guest_likes_per_ip' => 5, // most guest likes one IP address can leave on a comment. 0 for no limit
    'max_length' => 10000, // most characters in a comment, reply or edit. 0 for no limit
    'link_rel' => 'nofollow ugc noopener', // rel on links to other sites. null to leave it out
    'allow_images' => true, // false shows an image from another site as a link to it
    'honeypot' => true, // a hidden field that only bots fill in. Their comment is dropped
    'rate_limit' => [ // per user or per IP address
        'enabled' => true,
        'max_attempts' => 5, // comments and replies together. Edits and reports each get the same number
        'decay_seconds' => 60,
        'likes' => 30,
        'previews' => 30,
    ],
    'mentions' => [
        'scope' => 'all', // who an @mention finds: all, or commenters (people who commented in the same thread). Guests only find commenters
        'min_length' => 2,
        'throttle_attempts' => 20,
        'throttle_decay_seconds' => 60,
        'handle_column' => null, // e.g. 'username'. Without one, @jane_doe finds the user named Jane Doe
    ],
    'schema_org' => false,
    'replies_per_page' => 5,
];
