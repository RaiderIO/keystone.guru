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
        // The address of a page is made from its models, whose names a visitor who gets an error may not be allowed to see
        $isErrorPage = $view->getData()['isErrorPage'] ?? false;

        $view->with('canonicalUrl', $isErrorPage ? null : $this->canonicalUrlBuilder->getCanonicalUrl($this->request));
        $view->with('shareUrl', $isErrorPage
            ? $this->canonicalUrlBuilder->getRequestedUrl($this->request)
            : $this->canonicalUrlBuilder->getShareUrl($this->request));
    }
}
