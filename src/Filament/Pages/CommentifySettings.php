<?php

namespace Usamamuneerchaudhary\Commentify\Filament\Pages;

use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Usamamuneerchaudhary\Commentify\Filament\CommentifyPlugin;

class CommentifySettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|null|\BackedEnum $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|null|\UnitEnum $navigationGroup = 'Commentify';

    protected static ?int $navigationSort = 10;

    public ?array $data = [];

    /**
     * Follow CommentifyPlugin::authorize().
     */
    public static function canAccess(): bool
    {
        return CommentifyPlugin::allowsCurrentUser() && parent::canAccess();
    }

    /**
     * Sidebar label for the settings page.
     */
    public static function getNavigationLabel(): string
    {
        return 'Commentify Settings';
    }

    /**
     * Blade view that renders the settings form.
     */
    public function getView(): string
    {
        return 'commentify::pages.settings';
    }

    /**
     * Settings form bound to the commentify config.
     */
    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('General Settings')
                    ->schema([
                        Forms\Components\Select::make('css_framework')
                            ->label('CSS Framework')
                            ->options([
                                'tailwind' => 'Tailwind CSS',
                                'bootstrap' => 'Bootstrap',
                            ])
                            ->default('tailwind')
                            ->required()
                            ->helperText('Choose the CSS framework for comment components'),
                        Forms\Components\TextInput::make('users_route_prefix')
                            ->label('Users Route Prefix')
                            ->default('users')
                            ->required()
                            ->helperText('Used when User Profile Route is empty'),
                        Forms\Components\Select::make('users_route_key')
                            ->label('Users Route Key')
                            ->options([
                                'name' => 'Name (e.g. /users/jane)',
                                'id' => 'ID (e.g. /users/1)',
                            ])
                            ->default('name')
                            ->required()
                            ->helperText('Path segment when using the prefix (not a named route)'),
                        Forms\Components\TextInput::make('user_profile_route')
                            ->label('User Profile Route')
                            ->placeholder('users.show')
                            ->helperText('Optional named route; preferred over prefix + key'),
                        Forms\Components\TextInput::make('pagination_count')
                            ->label('Comments Per Page')
                            ->numeric()
                            ->default(10)
                            ->required(),
                        Forms\Components\Toggle::make('lazy')
                            ->label('Lazy-load threads')
                            ->helperText('Show a placeholder until the comment section enters the viewport. Leave off to keep comments in the first HTML response.')
                            ->default(false),
                        Forms\Components\Select::make('tree_loader')
                            ->label('Thread loader')
                            ->options([
                                'eager' => 'Eager load',
                                'cte' => 'Recursive query (CTE)',
                            ])
                            ->default('eager')
                            ->required()
                            ->helperText('CTE needs MySQL 8+, MariaDB 10.2+, PostgreSQL, SQLite, or SQL Server.'),
                        Forms\Components\TextInput::make('max_depth')
                            ->label('Maximum reply depth')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(50)
                            ->default(2)
                            ->required()
                            ->helperText('Reply levels loaded under each top-level comment. 2 matches the previous eager load.'),
                        Forms\Components\Toggle::make('comment_nesting')
                            ->label('Enable Comment Nesting')
                            ->default(true),
                        Forms\Components\Toggle::make('read_only')
                            ->label('Read Only Mode')
                            ->helperText('Disable all commenting functionality')
                            ->default(false),
                    ]),
                Section::make('Sorting & Display')
                    ->schema([
                        Forms\Components\Select::make('default_sort')
                            ->label('Default Sort Order')
                            ->options([
                                'newest' => 'Newest First',
                                'oldest' => 'Oldest First',
                                'most_liked' => 'Most Liked',
                                'most_replied' => 'Most Replied',
                            ])
                            ->default('newest')
                            ->required(),
                        Forms\Components\Toggle::make('enable_sorting')
                            ->label('Enable Sorting')
                            ->default(true),
                    ]),
                Section::make('Moderation')
                    ->schema([
                        Forms\Components\Toggle::make('require_approval')
                            ->label('Require Comment Approval')
                            ->helperText('When enabled, new comments will require manual approval before appearing on the frontend')
                            ->default(false),
                        Forms\Components\Toggle::make('guest_likes')
                            ->label('Let Guests Like Comments')
                            ->helperText('A guest like stores their IP address and browser')
                            ->default(true),
                        Forms\Components\Toggle::make('allow_images')
                            ->label('Show Images')
                            ->helperText('When disabled, an image in a comment is shown as a link to it')
                            ->default(true),
                        Forms\Components\Toggle::make('honeypot')
                            ->label('Honeypot')
                            ->helperText('A hidden field that only bots fill in')
                            ->default(true),
                        Forms\Components\TextInput::make('max_length')
                            ->label('Longest Comment')
                            ->numeric()
                            ->minValue(0)
                            ->default(10000)
                            ->helperText('In characters. 0 for no limit'),
                        Forms\Components\Toggle::make('enable_reporting')
                            ->label('Enable Comment Reporting')
                            ->default(true),
                        Forms\Components\TagsInput::make('report_reasons')
                            ->label('Report Reasons')
                            ->placeholder('Add report reason')
                            ->default(['spam', 'inappropriate', 'offensive', 'other']),
                    ]),
                Section::make('Features')
                    ->schema([
                        Forms\Components\Select::make('theme')
                            ->label('Theme Mode')
                            ->options([
                                'light' => 'Light',
                                'dark' => 'Dark',
                                'auto' => 'Auto (System Preference)',
                            ])
                            ->default('auto')
                            ->required(),
                        Forms\Components\Toggle::make('enable_emoji_picker')
                            ->label('Enable Emoji Picker')
                            ->default(true),
                        Forms\Components\Toggle::make('enable_markdown_toolbar')
                            ->label('Enable Markdown Toolbar')
                            ->helperText('Show formatting buttons (bold, italic, code, link, lists) on the comment composer')
                            ->default(true),
                        Forms\Components\Toggle::make('enable_markdown_preview')
                            ->label('Enable Markdown Preview')
                            ->helperText('Show Write/Preview tabs on the comment composer')
                            ->default(true),
                    ]),
                Section::make('Notifications')
                    ->schema([
                        Forms\Components\Toggle::make('enable_notifications')
                            ->label('Enable Notifications')
                            ->default(false),
                        Forms\Components\CheckboxList::make('notification_channels')
                            ->label('Notification Channels')
                            ->options([
                                'database' => 'Database',
                                'mail' => 'Email',
                                'broadcast' => 'Broadcast (WebSocket)',
                            ])
                            ->default(['database'])
                            ->visible(fn ($get) => $get('enable_notifications')),
                    ]),
            ])
            ->statePath('data');
    }

    /**
     * Fill the form from the current commentify config.
     */
    public function mount(): void
    {
        $this->form->fill(config('commentify', []));
    }

    /**
     * Write the form state back to config/commentify.php.
     */
    public function save(): void
    {
        $data = $this->form->getState();

        // Save to config file
        $configPath = config_path('commentify.php');

        if (file_exists($configPath)) {
            $config = require $configPath;
            $config = array_merge($config, $data);

            file_put_contents(
                $configPath,
                "<?php\n\nreturn ".var_export($config, true).";\n"
            );

            // Clear config cache
            if (function_exists('config')) {
                app()->make('config')->set('commentify', $config);
            }
        }

        Notification::make()
            ->title('Settings saved successfully')
            ->success()
            ->send();
    }
}
