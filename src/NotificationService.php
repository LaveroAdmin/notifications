<?php

namespace LaveroAdmin\Admin\Notifications;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use LaveroAdmin\Admin\Notifications\Models\NotificationChannel;
use LaveroAdmin\Admin\Notifications\Models\NotificationLog;

class NotificationService
{
    public static function dispatch(string $event, string $title, string $message): void
    {
        foreach (NotificationChannel::getActiveCached() as $channel) {
            $events = (array) ($channel['events'] ?? []);
            if (!empty($events) && !in_array($event, $events, true) && !in_array('*', $events, true)) {
                continue;
            }
            static::sendToChannel($channel, $event, $title, $message);
        }
    }

    /**
     * Validate that a webhook URL uses HTTP(S) and does not resolve to private/reserved IPs unless allowed.
     *
     * @param string $url Target webhook URL.
     *
     * @return bool
     */
    protected static function isSafeWebhookUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parsed = parse_url($url);
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));

        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        if ((bool) config('admin.extensions.notifications.allow_private_webhooks', false)) {
            return true;
        }

        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }

        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        return true;
    }

    public static function sendToChannel(array $channel, string $event, string $title, string $message): bool
    {
        $driver = $channel['driver'] ?? 'webhook';
        $cfg = (array) ($channel['config'] ?? []);

        try {
            if ($driver === 'telegram') {
                $botToken = trim((string) ($cfg['bot_token'] ?? ''));
                $chatId = trim((string) ($cfg['chat_id'] ?? ''));
                if ($botToken === '' || $chatId === '') {
                    throw new \RuntimeException('Missing Telegram bot_token or chat_id');
                }
                $resp = Http::timeout(10)->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                    'chat_id'    => $chatId,
                    'text'       => '<b>' . e($title) . "</b>\n" . e($message),
                    'parse_mode' => 'HTML',
                ]);
                if (!$resp->successful()) {
                    throw new \RuntimeException('Telegram HTTP ' . $resp->status());
                }
            } elseif ($driver === 'webhook') {
                $url = trim((string) ($cfg['url'] ?? ''));
                if ($url === '') {
                    throw new \RuntimeException('Missing webhook URL');
                }
                if (!static::isSafeWebhookUrl($url)) {
                    throw new \RuntimeException('Webhook URL is not allowed.');
                }
                $resp = Http::timeout(10)->post($url, [
                    'event'   => $event,
                    'title'   => $title,
                    'message' => $message,
                    'text'    => "{$title}: {$message}",
                ]);
                if (!$resp->successful()) {
                    throw new \RuntimeException('Webhook HTTP ' . $resp->status());
                }
            } elseif ($driver === 'email') {
                $to = trim((string) ($cfg['email'] ?? ''));
                if ($to === '') {
                    throw new \RuntimeException('Missing recipient email');
                }
                Mail::raw($message, static function ($mail) use ($to, $title) {
                    $mail->to($to)->subject($title);
                });
            }

            NotificationLog::create([
                'channel_id' => $channel['id'] ?? null,
                'event'      => $event,
                'title'      => $title,
                'message'    => $message,
                'status'     => 'sent',
            ]);

            return true;
        } catch (\Throwable $e) {
            try {
                NotificationLog::create([
                    'channel_id' => $channel['id'] ?? null,
                    'event'      => $event,
                    'title'      => $title,
                    'message'    => $message,
                    'status'     => 'failed',
                    'error'      => $e->getMessage(),
                ]);
            } catch (\Throwable) {
            }

            return false;
        }
    }
}
