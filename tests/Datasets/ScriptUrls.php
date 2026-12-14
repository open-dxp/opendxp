<?php

declare(strict_types=1);

dataset('script urls', [
    'javascript' => 'javascript:alert(1)',
    'vbscript' => 'vbscript:msgbox(1)',
    'an html data url' => 'data:text/html,<script>alert(1)</script>',
    'an svg data url' => 'data:image/svg+xml,<svg onload="alert(1)"/>',
    'a scheme with a tab' => "java\tscript:alert(1)",
    'a scheme with a character reference' => 'javascript&#58;alert(1)',
]);
