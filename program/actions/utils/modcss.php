<?php

/*
 +-----------------------------------------------------------------------+
 | This file is part of the Roundcube Webmail client                     |
 |                                                                       |
 | Copyright (C) The Roundcube Dev Team                                  |
 |                                                                       |
 | Licensed under the GNU General Public License version 3 or            |
 | any later version with exceptions for skins & plugins.                |
 | See the README file for a full license statement.                     |
 |                                                                       |
 | PURPOSE:                                                              |
 |   Modify CSS source from a URL                                        |
 +-----------------------------------------------------------------------+
 | Author: Thomas Bruederli <roundcube@gmail.com>                        |
 | Author: Aleksander Machniak <alec@alec.pl>                            |
 +-----------------------------------------------------------------------+
*/

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;

class rcmail_action_utils_modcss extends rcmail_action
{
    private const MAX_SIZE = 1 * 1024 * 1024;

    /**
     * Request handler.
     *
     * @param array $args Arguments from the previous step(s)
     */
    #[\Override]
    public function run($args = [])
    {
        $rcmail = rcmail::get_instance();

        $url = rcube_utils::get_input_string('_u', rcube_utils::INPUT_GET);
        $url = preg_replace('![^a-z0-9.-]!i', '', $url);

        if ($url === null || empty($_SESSION['modcssurls'][$url])) {
            $rcmail->output->sendExitError(403, 'Unauthorized request');
        }

        if (!function_exists('curl_exec')) {
            rcube::raise_error('PHP curl extension not loaded', true, false);
            $rcmail->output->sendExitError(403, 'Invalid URL');
        }

        $realurl = $_SESSION['modcssurls'][$url];
        $parsed = parse_url($realurl);

        if (empty($parsed) || empty($parsed['host'])) {
            $rcmail->output->sendExitError(403, 'Invalid URL');
        }

        $scheme = strtolower($parsed['scheme'] ?? 'http');
        $host = $parsed['host'];
        $port = $parsed['port'] ?? ($scheme == 'https' ? 443 : 80);

        // validate URL and don't allow any other connections than http(s)
        if ($scheme != 'http' && $scheme != 'https') {
            $rcmail->output->sendExitError(403, 'Invalid URL');
        }

        // allow only hosts that resolve to an IP address
        if (!($ip = self::host2ip($host))) {
            $rcmail->output->sendExitError(403, 'Invalid URL host');
        }

        // do not reach to a local network for security
        // also skip non-parseable addresses
        if (in_array(rcube_utils::is_local_ip($ip), [true, null], true)) {
            $rcmail->output->sendExitError(403, 'Local network host');
        }

        // TODO: block access to self ($_SERVER['HTTP_HOST']?)

        $source = false;
        $ctype = null;

        try {
            // Note: We force CURL so we can do IP address pinning
            $curl_options = [
                \CURLOPT_MAXFILESIZE => self::MAX_SIZE,
            ];

            // An IP literal needs no name resolution. libcurl before 8.13
            // also fails on a bracketed IPv6 host in CURLOPT_RESOLVE.
            if (filter_var(trim($host, '[]'), \FILTER_VALIDATE_IP) === false) {
                $curl_options[\CURLOPT_RESOLVE] = ["{$host}:{$port}:" . (str_contains($ip, ':') ? "[{$ip}]" : $ip)];
            }

            $options = [
                'allow_redirects' => false,
                'timeout' => 10,
                'stream' => false,
                // CURLOPT_MAXFILESIZE stops a transfer of unknown size only with libcurl >= 8.4
                'sink' => self::limited_sink(self::MAX_SIZE),
            ];

            // Merge the options with the global configuration,
            // keep the integer CURLOPT_* keys, our options win
            $config = $options + ($rcmail->config->get('http_client') ?? []);
            $config['curl'] = $curl_options + ($config['curl'] ?? []);

            $client = rcube::get_instance()->get_http_client($config);
            $response = $client->get($realurl);

            $ctype = $response->getHeader('Content-Type');
            $ctype = !empty($ctype) ? $ctype[0] : '';

            $stream = $response->getBody();
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
            $source = '';
            while (!$stream->eof() && strlen($source) < self::MAX_SIZE) {
                $source .= $stream->read(1024);
            }
            $stream->close();
        } catch (\Throwable $e) {
            rcube::raise_error($e, true, false);
        }

        $cid = rcube_utils::get_input_string('_c', rcube_utils::INPUT_GET);
        $prefix = rcube_utils::get_input_string('_p', rcube_utils::INPUT_GET);

        $container_id = preg_replace('/[^a-z0-9]/i', '', $cid);
        $css_prefix = preg_replace('/[^a-z0-9]/i', '', $prefix);

        if ($source !== false && self::is_valid_css($source, $ctype)) {
            $rcmail->output->sendExit(
                rcube_utils::mod_css_styles($source, $container_id, false, $css_prefix),
                [
                    'Content-Type: text/css',
                    'X-Content-Type-Options: nosniff',
                ]
            );
        }

        $rcmail->output->sendExitError(404, 'Invalid response returned by server');
    }

    /**
     * Do basic response validation
     */
    private static function is_valid_css(string $source, $ctype): bool
    {
        // Because we can't block all requests to local services we have to be strict
        // on what we proxy to the browser. Here we check if we deal with css or not.

        return preg_match('~^text/(css|plain)~i', (string) $ctype)
            // exclude json and html/xml (ignore leading whitespace and BOM)
            && !preg_match('~^[{<]~', ltrim($source, " \f\n\r\t\v\x00\xFE\xFF\xEF\xBB\xBF"))
            && str_contains($source, '{')
            && str_contains($source, '}')
            && str_contains($source, ':');
    }

    /**
     * Temp stream that stores at most $max bytes. On a longer body the short
     * write makes curl abort the transfer (CURLE_WRITE_ERROR).
     */
    private static function limited_sink(int $max): StreamInterface
    {
        return new class(Utils::streamFor(fopen('php://temp', 'w+')), $max) implements StreamInterface {
            use StreamDecoratorTrait;

            /** @var StreamInterface */
            private $stream;

            /** @var int */
            private $written = 0;

            /** @var int */
            private $max;

            public function __construct(StreamInterface $stream, int $max)
            {
                $this->stream = $stream;
                $this->max = $max;
            }

            #[\Override]
            public function write($string): int
            {
                $this->written += strlen($string);

                return $this->written > $this->max ? 0 : $this->stream->write($string);
            }
        };
    }

    /**
     * Resolve hostname into an IP address
     */
    private static function host2ip($host): ?string
    {
        if (!empty($host)) {
            $host = trim($host, '[]');

            // Is it already a valid IP address?
            if (inet_pton($host) !== false) {
                return $host;
            }

            // Find IPv4 address
            if (($ip = gethostbyname($host)) && $ip !== $host) {
                return $ip;
            }

            // Find IPv6 address (ignore warnings)
            set_error_handler(static function () {}, \E_WARNING);
            $dns = dns_get_record($host, \DNS_AAAA);
            restore_error_handler();

            if ($dns) {
                foreach ($dns as $record) {
                    if ($record['type'] == 'AAAA') {
                        return $record['ipv6'];
                    }
                }
            }
        }

        return null;
    }
}
