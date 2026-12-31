<?php
namespace Vpoisk;

/** Keep only currently public paths, content digests and notifications awaiting delivery. */
final class IndexNowQueue
{
    private const HOST = 'v-poisk.ru';
    private const REPEAT = 600;

    public static function update(array &$state, array $pages, int $now): void
    {
        if (!$state) {
            // Installation: never submit an archive just because the service is new.
            $state = ['pages'=>$pages, 'pending'=>[], 'recent'=>[], 'status'=>0, 'attempt'=>0, 'retry'=>0];
        }
        if (!isset($state['pages'], $state['pending'], $state['recent'])) {
            throw new \RuntimeException('Invalid IndexNow state');
        }
        $state['recent'] = array_filter($state['recent'], static fn($sent) => $sent + self::REPEAT > $now);
        $changed = array_diff_assoc($pages, $state['pages']) + array_diff_key($state['pages'], $pages);
        foreach ($changed as $path => $_) {
            $state['pending'][$path] = true;
            $state['pending'][str_starts_with($path, '/novosti/') ? '/novosti/' : '/'] = true;
        }
        $state['pages'] = $pages;
    }

    public static function batch(array $state, int $now): array
    {
        if ($state['retry'] > $now) return [];
        $batch = [];
        foreach ($state['pending'] as $path => $_) {
            $sent = $state['recent'][hash('sha256', $path)] ?? null;
            if ($sent !== null && $now < $sent + self::REPEAT) continue;
            $batch[] = $path;
            if (count($batch) >= ($state['batchSize'] ?? 200)) break;
        }
        return $batch;
    }

    public static function result(array &$state, array $batch, int $status, int $now): void
    {
        $state['status'] = $status;
        $state['lastAttempt'] = $now;
        $state['lastCount'] = count($batch);
        if ($status === 422) {
            // A malformed address must not block unrelated changes. Split the
            // batch, then defer just the rejected URL once it is identified.
            if (count($batch) > 1) {
                $state['batchSize'] = intdiv(count($batch), 2);
            } else {
                $path = $batch[0];
                unset($state['pending'][$path]);
                $state['pending'][$path] = true;
                $state['recent'][hash('sha256', $path)] = $now + 21600 - self::REPEAT;
                unset($state['batchSize']);
            }
            $state['retry'] = $now + 60;
            return;
        }
        if ($status === 200) {
            foreach ($batch as $path) {
                unset($state['pending'][$path]);
                $state['recent'][hash('sha256', $path)] = $now;
            }
            $state['lastSuccess'] = $now;
            $state['attempt'] = $state['retry'] = 0;
            if (!$state['pending']) unset($state['batchSize']);
            return;
        }
        // 202 is a pending key check. Retain the batch until Yandex confirms it.
        $state['attempt'] = min($state['attempt'] + 1, 8);
        $delay = in_array($status, [202, 429], true) ? 600 : 60;
        if ($status >= 400 && $status < 500 && $status !== 429) $delay = 1800;
        $state['retry'] = $now + min(21600, $delay * (2 ** ($state['attempt'] - 1)));
    }

    public static function send(array $paths, string $key): int
    {
        if (!$paths || !preg_match('/^[a-zA-Z0-9-]{8,128}$/D', $key)) throw new \RuntimeException('IndexNow configuration');
        $urls = [];
        foreach ($paths as $path) {
            if (!preg_match('~^/(?:$|novosti/$|(?:novosti|spisok-propavshix)/[A-Za-z0-9._%/-]+$)~D', $path)) {
                throw new \RuntimeException('Unexpected IndexNow path');
            }
            $urls[] = 'https://' . self::HOST . $path;
        }
        $data = json_encode(['host'=>self::HOST, 'key'=>$key, 'urlList'=>$urls], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $ch = curl_init('https://yandex.com/indexnow');
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $data, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
            CURLOPT_CONNECTTIMEOUT_MS => 1500, CURLOPT_TIMEOUT_MS => 4500,
        ]);
        $code = curl_exec($ch) === false ? 0 : (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return $code;
    }
}
