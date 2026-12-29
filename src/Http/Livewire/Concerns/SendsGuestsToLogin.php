<?php

namespace Usamamuneerchaudhary\Commentify\Http\Livewire\Concerns;

use Livewire\Livewire;
use Usamamuneerchaudhary\Commentify\Support\LoginUrl;

trait SendsGuestsToLogin
{
    /**
     * Send a guest to the login page, and back to these comments once they are in.
     */
    public function logIn(): void
    {
        $page = Livewire::originalUrl().'#comments';
        $url = LoginUrl::url($page);

        if ($url === null || auth()->check()) {
            return;
        }

        session()->put('url.intended', $page);
        $this->redirect($url);
    }
}
