<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

final class CatalogOrder
{
    private const FAVORITES = [
        'netflix', 'spotify', 'chatgpt', 'youtube-premium', 'disney-plus',
        'prime-video', 'figma', 'github', 'notion', 'apple-music',
        'claude', 'google-one', 'icloud-plus', 'max', 'playstation-plus',
        'microsoft-365', 'canva', 'discord-nitro', 'ionos', 'dropbox',
    ];

    private const SERVICES = [
        '1password', 'adobe-creative-cloud', 'linode', 'amazon-music', 'apple-music',
        'apple-tv', 'asana', 'atresplayer', 'audible', 'audiobooks-com',
        'aws', 'backblaze', 'bandcamp', 'bitbucket', 'bitwarden',
        'bumble', 'calendly', 'canva', 'character-ai', 'chatgpt',
        'chess-com', 'claude', 'clickup', 'cloudflare', 'codepen',
        'cohere', 'coursera', 'crunchyroll', 'cursor', 'dazn',
        'deepseek', 'deezer', 'digitalocean', 'discord-nitro', 'disney-plus',
        'docker', 'docusign', 'dropbox', 'duolingo', 'ea-play',
        'el-pais', 'elevenlabs', 'evernote', 'expressvpn', 'figma',
        'filmin', 'final-fantasy-xiv', 'firebase', 'freeletics', 'fubo',
        'geforce-now', 'github', 'gitlab', 'glovo-prime', 'godaddy',
        'gog', 'google-cloud', 'google-gemini', 'google-one', 'google-workspace',
        'grammarly', 'grok', 'max', 'headspace', 'heroku',
        'hetzner', 'hostinger', 'hugging-face', 'humble-choice', 'icloud-plus',
        'ionos', 'jetbrains', 'jira', 'kimi', 'linear',
        'linkedin-premium', 'lovable', 'make', 'malwarebytes', 'mega',
        'microsoft-365', 'microsoft-copilot', 'midjourney', 'miro', 'mistral-ai',
        'monday-com', 'movistar-plus', 'mubi', 'mullvad-vpn', 'n8n',
        'namecheap', 'netflix', 'netlify', 'ngrok', 'nintendo-switch-online',
        'nordvpn', 'notion', 'obsidian-sync', 'onedrive', 'oracle-cloud',
        'ovhcloud', 'paramount-plus', 'patreon', 'pcloud', 'perplexity',
        'playstation-plus', 'plex-pass', 'poe', 'postman', 'prime-video',
        'proton-mail', 'proton-vpn', 'qobuz', 'railway', 'rakuten-tv',
        'render', 'replit', 'revolut-premium', 'roblox-premium', 'runescape',
        'runway', 'scaleway', 'sentry', 'siriusxm', 'skyshowtime',
        'slack', 'soundcloud', 'spotify', 'strava', 'suno',
        'supabase', 'surfshark', 'tidal', 'tinder', 'todoist',
        'trello', 'tunein', 'twitch', 'uber-one', 'ubisoft-plus',
        'vercel', 'vimeo', 'vultr', 'windsurf', 'world-of-warcraft',
        'xbox-game-pass', 'youtube-music', 'youtube-premium', 'zapier', 'zoom',
    ];

    /** Nova conserva la selección destacada existente y añade Appbox al final de ese bloque. */
    public static function featuredInNova(): array
    {
        return [...self::FAVORITES, 'appbox'];
    }

    public static function apply(Builder $query, bool $popularFirst = true): Builder
    {
        $slugs = $popularFirst
            ? array_values(array_unique([...self::FAVORITES, ...self::SERVICES]))
            : self::SERVICES;
        $cases = [];
        foreach (array_keys($slugs) as $position) {
            $cases[] = "WHEN ? THEN $position";
        }

        return $query->orderByRaw('CASE slug '.implode(' ', $cases).' ELSE 150 END', $slugs)
            ->orderBy('name')->orderBy('id');
    }
}
