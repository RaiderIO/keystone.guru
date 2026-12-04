<?php

namespace App\Http\Middleware\Language;

use App;
use Carbon\Carbon;
use Closure;
use Date;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Jenssegers\Agent\Agent;

class SetLocaleFixed
{
    /**
     * This function checks if language to set is an allowed lang of config.
     *
     * @param string $locale
     **/
    private function setLocale($locale): void
    {
        // Check if is allowed and set default locale if not
        if (!language()->allowed($locale)) {
            $locale = (string)config('app.locale');
        }

        // Set app language
        App::setLocale($locale);

        // Remove AI suffix if it was there just for the Carbon/Date setLocale functions
        $locale = (string)Str::replace('_ai', '', $locale);

        // Set carbon language
        if (config('language.carbon')) {
            // Carbon uses only language code
            if (config('language.mode.code') == 'long') {
                $locale = explode('-', (string)$locale)[0];
            }

            Carbon::setLocale($locale);
        }

        // Set date language
        if (config('language.date')) {
            // Date uses only language code
            if (config('language.mode.code') == 'long') {
                $locale = explode('-', (string)$locale)[0];
            }

            Date::setLocale($locale);
        }
    }

    public function setDefaultLocale(): void
    {
        if (config('language.auto')) {
            $languages = new Agent()->languages();

            $this->setLocale(empty($languages) ? config('app.locale') : reset($languages));
        } else {
            $this->setLocale(config('app.locale'));
        }
    }

    public function setUserLocale(): void
    {
        $user = auth()->user();

        if ($user?->locale) {
            $this->setLocale($user->locale);
        } else {
            $this->setDefaultLocale();
        }
    }

    /**
     * @param \Illuminate\Http\Request $request
     */
    public function setSystemLocale($request): void
    {
        if ($request->session()->has('locale')) {
            $this->setLocale(session('locale'));
        } else {
            $this->setDefaultLocale();
        }
    }

    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure $next
     *
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if ($request->has('lang')) {
            $this->setLocale($request->get('lang'));
        } elseif (auth()->check()) {
            $this->setUserLocale();
        } else {
            $this->setSystemLocale($request);
        }

        return $next($request);
    }
}
