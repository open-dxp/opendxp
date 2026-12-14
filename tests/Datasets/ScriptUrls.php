<?php

declare(strict_types=1);

/**
 * OpenDXP
 *
 * This source file is licensed under the GNU General Public License version 3 (GPLv3).
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 *
 * @copyright  Copyright (c) OpenDXP (https://www.opendxp.io)
 * @license    https://www.gnu.org/licenses/gpl-3.0.html  GNU General Public License version 3 (GPLv3)
 */

dataset('script urls', [
    'javascript' => 'javascript:alert(1)',
    'vbscript' => 'vbscript:msgbox(1)',
    'an html data url' => 'data:text/html,<script>alert(1)</script>',
    'an svg data url' => 'data:image/svg+xml,<svg onload="alert(1)"/>',
    'a scheme with a tab' => "java\tscript:alert(1)",
    'a scheme with a character reference' => 'javascript&#58;alert(1)',
]);
