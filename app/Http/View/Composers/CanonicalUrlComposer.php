<?php

namespace App\Http\View\Composers;

use App\Http\View\CanonicalUrlBuilder;
use Illuminate\Http\Request;
use Illuminate\View\View;

readonly class CanonicalUrlComposer implements ViewComposerInterface
{
    public function __construct(
        private CanonicalUrlBuilder $canonicalUrlBuilder,
        private Request             $request,
    ) {
    }

    public function compose(View $view): void
    {
        $view->with('canonicalUrl', $this->canonicalUrlBuilder->getCanonicalUrl($this->request));
        $view->with('shareUrl', $this->canonicalUrlBuilder->getShareUrl($this->request));
    }
}
