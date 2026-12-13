<?php

namespace App\Support\Routing;

use Tighten\Ziggy\Output\MergeScript;

/** Second appel de @routes dans une même requête : même liste allégée. */
class CompactZiggyMergeScript extends MergeScript
{
    public function __toString(): string
    {
        $routes = json_encode(CompactZiggy::toArray($this->ziggy)['routes'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return <<<HTML
        <script type="text/javascript"{$this->nonce}>Object.assign(Ziggy.routes,{$routes});</script>
        HTML;
    }
}
