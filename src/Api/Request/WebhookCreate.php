<?php

namespace OblioSoftware\Api\Request;

use OblioSoftware\Api\RequestInterface;

class WebhookCreate implements RequestInterface {
    private $params = [];

    public function __construct(array $params)
    {
        $this->params = $params;
    }

    public function getMethod(): string
    {
        return 'POST';
    }

    public function getUri(): string
    {
        return 'api/webhooks';
    }

    public function getOptions(): array
    {
        $json = [
            'cif'      => $this->params['cif'] ?? null,
            'topic'    => $this->params['topic'] ?? null,
            'endpoint' => $this->params['endpoint'] ?? null,
        ];
        if (isset($this->params['api_key'])) {
            $json['api_key'] = $this->params['api_key'];
        }
        return ['json' => $json];
    }
}
