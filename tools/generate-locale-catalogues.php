<?php

declare(strict_types=1);

$directory = dirname(__DIR__) . '/Translate';
$catalogue = 'LocaleName';
$jsonFiles = glob($directory . '/' . $catalogue . '.*.json');
$read = static fn (string $file): array => json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
$english = $read($directory . '/' . $catalogue . '.en.json');
$escapeXml = static fn (string $value): string => str_replace(
    "\r", '&#13;', htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8'),
);
$encodeYaml = static fn (string $value): string => str_replace(
    "\u{0085}", '\\u0085', json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
);
$declaration = '<?xml version="1.0" encoding="UTF-8"?>';

foreach ($jsonFiles as $file) {
    [$domain, $locale] = explode('.', basename($file), 3);
    $targetLocale = $escapeXml($locale);
    $yaml = [];
    $xml = [$declaration, '<translations>'];
    $xliff = [
        $declaration,
        '<xliff version="1.2" xmlns="urn:oasis:names:tc:xliff:document:1.2">',
        '  <file source-language="en" target-language="' . $targetLocale . '" datatype="plaintext" original="' . $domain . '">',
        '    <body>',
    ];
    foreach ($read($file) as $key => $value) {
        $yaml[] = $key . ': ' . $encodeYaml($value);
        $id = $escapeXml($key);
        $target = $escapeXml($value);
        $source = $escapeXml($english[$key] ?? throw new RuntimeException('Missing English source for ' . $key));
        $xml[] = '  <text key="' . $id . '">' . $target . '</text>';
        $xliff[] = '      <trans-unit id="' . $id . '"><source>' . $source . '</source><target>'
            . $target . '</target></trans-unit>';
    }

    $xml[] = '</translations>';
    array_push($xliff, '    </body>', '  </file>', '</xliff>');
    foreach (['yaml' => $yaml, 'xml' => $xml, 'xlf' => $xliff] as $format => $lines) {
        $output = $directory . '/' . $domain . '.' . $locale . '.' . $format;
        if (file_put_contents($output, implode("\n", $lines) . "\n") === false) {
            throw new RuntimeException('Unable to write ' . $output);
        }
    }
}

fwrite(STDOUT, sprintf("Generated YAML, XML and XLIFF for %d JSON catalogues.\n", count($jsonFiles)));
