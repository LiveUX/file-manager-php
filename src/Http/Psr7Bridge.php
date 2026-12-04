<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Http;

use LiveUX\FileManager\FileManager;
use RuntimeException;

/**
 * Optional PSR-7 bridge for Slim, Mezzio, Laravel, Spiral, and CodeIgniter 4.
 * Requires `psr/http-message` ONLY when invoked.
 */
final readonly class Psr7Bridge
{
    public function __construct(private FileManager $fileManager)
    {
    }

    /**
     * Handles any PSR-7 ServerRequestInterface and returns a PSR-7 ResponseInterface
     * using the provided PSR-17 ResponseFactoryInterface.
     */
    public function handle(object $serverRequest, object $responseFactory): object
    {
        if (!method_exists($serverRequest, 'getMethod') || !method_exists($responseFactory, 'createResponse')) {
            throw new RuntimeException('Valid PSR-7 ServerRequestInterface and PSR-17 ResponseFactoryInterface are required.');
        }

        $headers = [];
        foreach ($serverRequest->getHeaders() as $name => $values) {
            $headers[strtolower((string) $name)] = implode(', ', $values);
        }

        $query = [];
        foreach ($serverRequest->getQueryParams() as $k => $v) {
            if (is_scalar($v)) {
                $query[(string) $k] = (string) $v;
            }
        }

        $parsedBody = $serverRequest->getParsedBody();
        $internalReq = new Request(
            method: strtoupper((string) $serverRequest->getMethod()),
            path: (string) $serverRequest->getUri()->getPath(),
            query: $query,
            headers: $headers,
            rawBody: (string) $serverRequest->getBody(),
            post: is_array($parsedBody) ? $parsedBody : [],
            files: $_FILES,
        );

        $internalRes = $this->fileManager->handle($internalReq);
        $psrResponse = $responseFactory->createResponse($internalRes->statusCode);
        foreach ($internalRes->headers as $name => $val) {
            $psrResponse = $psrResponse->withHeader($name, $val);
        }
        $psrResponse->getBody()->write($internalRes->body);

        return $psrResponse;
    }
}
