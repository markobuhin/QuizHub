<?php
declare(strict_types=1);

namespace App\Core;

use XMLWriter;

/**
 * Jedinstven oblik odgovora vlastitog API-ja.
 *   uspjeh:  {"data": ..., "meta": {...}}
 *   greška:  {"error": {"status": 400, "message": "...", "details": {...}}}
 * Zadani format je JSON; XML se dobiva s ?format=xml ili zaglavljem Accept: application/xml.
 */
final class ApiResponse
{
    public static function wantsXml(): bool
    {
        $format = strtolower((string) ($_GET['format'] ?? ''));
        if ($format !== '') {
            return $format === 'xml';
        }
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        return str_contains($accept, 'application/xml') && !str_contains($accept, 'application/json');
    }

    public static function ok(mixed $data, int $status = 200, ?array $meta = null, array $headers = []): never
    {
        $body = ['data' => $data];
        if ($meta !== null) {
            $body['meta'] = $meta;
        }
        self::send($status, $body, $headers);
    }

    /** 204 No Content: bez tijela odgovora. */
    public static function noContent(): never
    {
        http_response_code(204);
        exit;
    }

    public static function error(int $status, string $message, array $details = [], array $headers = []): never
    {
        $error = ['status' => $status, 'message' => $message];
        if ($details !== []) {
            $error['details'] = $details;
        }
        self::send($status, ['error' => $error], $headers);
    }

    private static function send(int $status, array $body, array $headers): never
    {
        http_response_code($status);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        foreach ($headers as $name => $value) {
            header("$name: $value");
        }
        if (self::wantsXml()) {
            header('Content-Type: application/xml; charset=utf-8');
            echo self::toXml($body);
        } else {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        }
        exit;
    }

    public static function toXml(array $body): string
    {
        $w = new XMLWriter();
        $w->openMemory();
        $w->setIndent(true);
        $w->startDocument('1.0', 'UTF-8');
        $w->startElement('response');
        self::writeXml($w, $body);
        $w->endElement();
        $w->endDocument();
        return $w->outputMemory();
    }

    private static function writeXml(XMLWriter $w, array $data): void
    {
        $isList = array_is_list($data);
        foreach ($data as $key => $value) {
            // Elementi liste su <item>; ključevi koji nisu valjana XML imena se prepravljaju.
            $name = $isList ? 'item' : (preg_match('/^[A-Za-z_][\w.-]*$/', (string) $key) ? (string) $key : 'field');
            $w->startElement($name);
            if (is_array($value)) {
                self::writeXml($w, $value);
            } elseif ($value === null) {
                $w->writeAttribute('nil', 'true');
            } elseif (is_bool($value)) {
                $w->text($value ? 'true' : 'false');
            } else {
                $w->text((string) $value);
            }
            $w->endElement();
        }
    }
}
