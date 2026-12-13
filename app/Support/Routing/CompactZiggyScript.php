<?php

namespace App\Support\Routing;

use Tighten\Ziggy\Output\Script;

/** Sortie de la directive @routes, avec la liste de routes allégée. */
class CompactZiggyScript extends Script
{
    public function __toString(): string
    {
        $routes = CompactZiggy::toJson($this->ziggy);

        return <<<HTML
        <script type="text/javascript"{$this->nonce}>const Ziggy={$routes};{$this->function}</script>
        HTML;
    }
}
