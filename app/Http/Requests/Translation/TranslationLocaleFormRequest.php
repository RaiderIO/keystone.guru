<?php

namespace App\Http\Requests\Translation;

use App\Service\Translation\TranslationCatalogServiceInterface;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A page of the translation catalog for the locale in the URL. A locale not open for translation is not found.
 */
class TranslationLocaleFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        return $this->getLocaleName() === null ? Response::denyAsNotFound() : Response::allow();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function getLocale(): string
    {
        return (string)$this->route('locale');
    }

    /**
     * The native name of the locale in the URL, or null when it is not open for translation.
     */
    public function getLocaleName(): ?string
    {
        return once(fn(): ?string => $this->getTranslationCatalogService()->getLocales()->get($this->getLocale()));
    }

    protected function getTranslationCatalogService(): TranslationCatalogServiceInterface
    {
        return app(TranslationCatalogServiceInterface::class);
    }
}
