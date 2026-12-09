<?php

declare(strict_types=1);

$report = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$allowed = ['MIT', 'BSD-2-Clause', 'BSD-3-Clause', 'Apache-2.0'];

foreach ($report['dependencies'] as $name => $package) {
    $licenses = $package['license'];
    if ($licenses === [] || array_diff($licenses, $allowed) !== []) {
        throw new RuntimeException(sprintf('%s needs a license review (%s).', $name, implode(', ', $licenses)));
    }
}
