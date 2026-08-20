<?php

declare(strict_types=1);

namespace CareerStudioMax\CSTM2;

/**
 * Official PHP SDK for the CSTM-2 CareerStudioMax Model API — 8
 * independent, career-native model families. Each family uses its own
 * key prefix (cstm_lm_, cstm_em_, ...); a key only works on its own
 * family's endpoints. Generate keys at careerstudiomax.com/developer.
 *
 *   $client = new CSTM2Client('cstm_lm_your_key_here');
 *   $resp = $client->careerlm->chat(['messages' => [['role' => 'user', 'content' => '...']]]);
 */
class CSTM2Error extends \Exception
{
    public string $code;
    public int $statusCode;

    public function __construct(string $message, string $code = 'api_error', int $statusCode = 500)
    {
        parent::__construct($message);
        $this->code = $code;
        $this->statusCode = $statusCode;
    }
}

class CSTM2Client
{
    private string $apiKey;
    private string $baseUrl;
    private int $timeout;

    public CareerLM $careerlm;
    public CareerEmbed $careerembed;
    public CareerScore $careerscore;
    public CareerAgent $careeragent;
    public CareerVoice $careervoice;
    public CareerVision $careervision;
    public CareerVideo $careervideo;
    public CareerWebAPI $careerwebapi;

    public function __construct(string $apiKey, string $baseUrl = 'https://api.careerstudiomax.com/api/cstm2', int $timeout = 30)
    {
        if ($apiKey === '') {
            throw new CSTM2Error('API key is required — generate one at careerstudiomax.com/developer', 'missing_api_key', 0);
        }
        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->timeout = $timeout;

        $this->careerlm     = new CareerLM($this);
        $this->careerembed  = new CareerEmbed($this);
        $this->careerscore  = new CareerScore($this);
        $this->careeragent  = new CareerAgent($this);
        $this->careervoice  = new CareerVoice($this);
        $this->careervision = new CareerVision($this);
        $this->careervideo  = new CareerVideo($this);
        $this->careerwebapi = new CareerWebAPI($this);
    }

    /** @internal */
    public function get(string $path): array
    {
        return $this->request('GET', $path, null);
    }

    /** @internal */
    public function post(string $path, array $body = []): array
    {
        return $this->request('POST', $path, array_filter($body, fn ($v) => $v !== null));
    }

    private function request(string $method, string $path, ?array $body): array
    {
        $ch = curl_init($this->baseUrl . $path);
        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json',
            'User-Agent: cstm2-php/1.0.0',
        ];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }

        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new CSTM2Error("Could not reach the CSTM-2 API: {$err}", 'connection_error', 0);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $data = json_decode($raw, true) ?? [];

        if ($status >= 400) {
            $message = $data['message'] ?? $data['error']['message'] ?? 'Request failed';
            $code = $data['code'] ?? $data['error']['code'] ?? 'api_error';
            throw new CSTM2Error($message, $code, $status);
        }

        return $data;
    }

    /**
     * Consume an SSE endpoint (`data: {json}\n\n` per event, ends on
     * connection close — no explicit sentinel).
     *
     * @param callable(array): void $onEvent
     */
    public function stream(string $path, array $body, callable $onEvent): void
    {
        $ch = curl_init($this->baseUrl . $path);
        $buffer = '';

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->apiKey,
                'Content-Type: application/json',
                'Accept: text/event-stream',
            ],
            CURLOPT_POSTFIELDS     => json_encode(array_filter($body, fn ($v) => $v !== null)),
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$buffer, $onEvent) {
                $buffer .= $chunk;
                while (($pos = strpos($buffer, "\n\n")) !== false) {
                    $eventBlock = substr($buffer, 0, $pos);
                    $buffer = substr($buffer, $pos + 2);
                    foreach (explode("\n", $eventBlock) as $line) {
                        if (!str_starts_with($line, 'data:')) {
                            continue;
                        }
                        $payload = trim(substr($line, 5));
                        if ($payload === '') {
                            continue;
                        }
                        $parsed = json_decode($payload, true);
                        if ($parsed !== null) {
                            $onEvent($parsed);
                        }
                    }
                }
                return strlen($chunk);
            },
        ]);

        curl_exec($ch);
        if (curl_errno($ch)) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new CSTM2Error("Could not reach the CSTM-2 API: {$err}", 'connection_error', 0);
        }
        curl_close($ch);
    }
}

/** careerlm model family (cstm_lm_* keys) */
class CareerLM
{
    public function __construct(private CSTM2Client $client)
    {
    }

    public function chat(array $body): array
    {
        return $this->client->post('/v1/careerlm/chat', $body);
    }

    public function generate(array $body): array
    {
        return $this->client->post('/v1/careerlm/generate', $body);
    }

    public function chatStream(array $body, callable $onEvent): void
    {
        $this->client->stream('/v1/careerlm/chat/stream', $body, $onEvent);
    }
}

/** careerembed model family (cstm_em_* keys) */
class CareerEmbed
{
    public function __construct(private CSTM2Client $client)
    {
    }

    /** @param string|string[] $input */
    public function embed(string|array $input): array
    {
        return $this->client->post('/v1/careerembed/embed', ['input' => $input]);
    }

    public function similarity(string $textA, string $textB): array
    {
        return $this->client->post('/v1/careerembed/similarity', ['text_a' => $textA, 'text_b' => $textB]);
    }

    public function matchJobs(string $cvText, ?string $countryCode = null, int $limit = 10): array
    {
        return $this->client->post('/v1/careerembed/match-jobs', [
            'cv_text' => $cvText, 'country_code' => $countryCode, 'limit' => $limit,
        ]);
    }
}

/** careerscore model family (cstm_sc_* keys) */
class CareerScore
{
    public function __construct(private CSTM2Client $client)
    {
    }

    public function score(array $body): array
    {
        return $this->client->post('/v1/careerscore/score', $body);
    }

    public function batch(array $items): array
    {
        return $this->client->post('/v1/careerscore/batch', ['items' => $items]);
    }
}

/** careeragent model family (cstm_ag_* keys) */
class CareerAgent
{
    public function __construct(private CSTM2Client $client)
    {
    }

    public function runStream(array $body, callable $onEvent): void
    {
        $this->client->stream('/v1/careeragent/run/stream', $body, $onEvent);
    }

    public function jobSearchStream(array $body, callable $onEvent): void
    {
        $this->client->stream('/v1/careeragent/job-search/stream', $body, $onEvent);
    }
}

/** careervoice model family (cstm_vc_* keys) */
class CareerVoice
{
    public function __construct(private CSTM2Client $client)
    {
    }

    public function synthesise(array $body): array
    {
        return $this->client->post('/v1/careervoice/synthesise', $body);
    }
}

/** careervision model family (cstm_vi_* keys) */
class CareerVision
{
    public function __construct(private CSTM2Client $client)
    {
    }

    public function analyse(array $body): array
    {
        return $this->client->post('/v1/careervision/analyse', $body);
    }
}

/** careervideo model family (cstm_vd_* keys) */
class CareerVideo
{
    public function __construct(private CSTM2Client $client)
    {
    }

    public function analyse(array $body): array
    {
        return $this->client->post('/v1/careervideo/analyse', $body);
    }

    public function animate(array $body): array
    {
        return $this->client->post('/v1/careervideo/animate', $body);
    }

    public function animateStatus(string $id): array
    {
        return $this->client->get('/v1/careervideo/animate/status/' . rawurlencode($id));
    }

    public function cinematic(array $body): array
    {
        return $this->client->post('/v1/careervideo/cinematic', $body);
    }

    public function cinematicStatus(string $jobId): array
    {
        return $this->client->get('/v1/careervideo/cinematic/status/' . rawurlencode($jobId));
    }
}

/** careerwebapi model family (cstm_wb_* keys) */
class CareerWebAPI
{
    public function __construct(private CSTM2Client $client)
    {
    }

    public function searchStream(array $body, callable $onEvent): void
    {
        $this->client->stream('/v1/careerwebapi/search', $body, $onEvent);
    }
}
