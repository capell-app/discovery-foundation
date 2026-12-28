<?php

declare(strict_types=1);

namespace Capell\DiscoveryFoundation\Bridges\LayoutBuilder;

use Capell\Core\Facades\CapellCore;
use Capell\LayoutBuilder\Actions\ContentBlocks\KeepShownBlocksAction;

/** Only Layout Builder knows which blocks of a page visitors see. Without it the stored text is all there is. */
final class ShownBlocks
{
    /**
     * @param  string|array<array-key, mixed>|null  $content
     * @return string|array<array-key, mixed>|null
     */
    public static function of(string|array|null $content): string|array|null
    {
        return CapellCore::isPackageAvailable('capell-app/layout-builder')
            && CapellCore::isPackageEnabled('capell-app/layout-builder')
            ? KeepShownBlocksAction::run($content, onlyWordsOfNow: true)
            : $content;
    }
}
