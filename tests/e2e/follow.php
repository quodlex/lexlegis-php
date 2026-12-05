<?php

// Does what the install page says, in the current directory. The "sh run" block goes to run-laws.sh.
[, $page, $package] = $argv;

preg_match_all('/^```([^\n]*)\n(.*?)^```$/ms', file_get_contents($page), $blocks, PREG_SET_ORDER);

foreach ($blocks as [, $info, $body]) {
    [$language, $target] = explode(' ', "{$info} ", 3);
    $body = str_replace('/path/to/lexlegis-php', $package, $body);

    if ($language === 'sh' && $target === 'run') {
        file_put_contents('run-laws.sh', $body);
    } elseif ($language === 'sh') {
        passthru('sh -euc ' . escapeshellarg($body), $status);
        $status === 0 || exit($status);
    } elseif ($language === 'json') {
        $json = array_merge_recursive(json_decode(file_get_contents($target), true), json_decode($body, true, flags: JSON_THROW_ON_ERROR));
        file_put_contents($target, json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    } elseif ($language === 'xml') {
        $xml = str_replace('</testsuites>', "{$body}</testsuites>", file_get_contents($target), $count);
        $count === 1 || exit("no </testsuites> in {$target}\n");
        file_put_contents($target, $xml);
    } elseif ($language === 'php') {
        is_dir(dirname($target)) || mkdir(dirname($target), recursive: true);
        file_put_contents($target, $body);
    } elseif ($language !== 'text') {
        exit("unknown block on the install page: {$info}\n");
    }
}

is_file('run-laws.sh') || exit("no \"sh run\" block on the install page\n");
