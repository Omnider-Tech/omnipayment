<?php

declare(strict_types=1);

namespace OmniPayment\Support;

final class ThreeDFormBuilder
{
    /**
     * @param array<string, string> $fields
     */
    public function build(string $action, array $fields, string $title = '3D Secure'): string
    {
        $inputs = '';
        foreach ($fields as $name => $value) {
            $inputs .= sprintf(
                '<input type="hidden" name="%s" value="%s" />',
                htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            );
        }

        $action = htmlspecialchars($action, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html lang="tr">
<head><meta charset="utf-8"><title>{$title}</title></head>
<body onload="document.forms[0].submit()">
<form method="post" action="{$action}">
{$inputs}
<noscript><button type="submit">Continue</button></noscript>
</form>
</body>
</html>
HTML;
    }
}
