<?php

use Webkul\Admin\Services\InvoiceEditorService;

it('formats Kuwait phone numbers without country code or plus prefix', function (string $input, string $expected) {
    expect(InvoiceEditorService::formatDisplayPhone($input))->toBe($expected);
})->with([
    'plus 965' => ['+96596778295', '96778295'],
    'plus 965 with spaces' => ['+965 9677 8295', '96778295'],
    '00965 prefix' => ['0096596778295', '96778295'],
    '965 prefix without plus' => ['96596778295', '96778295'],
    'already local 8 digits' => ['96778295', '96778295'],
    'non-kuwait international strips plus only' => ['+966501234567', '966501234567'],
    'empty phone' => ['', ''],
]);
