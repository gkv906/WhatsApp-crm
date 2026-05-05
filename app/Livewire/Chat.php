<?php

namespace App\Livewire;

use Livewire\Component;
use Illuminate\Support\Facades\Http;

class Chat extends Component
{
    public $message = '';

    public function render()
    {
        return view('livewire.chat');
    }

    public function startTyping()
    {
        Http::post('/typing', [
            'username' => auth()->user()->name,
        ]);
    }

    public function stopTyping()
    {
        Http::post('/stop-typing', [
            'username' => auth()->user()->name,
        ]);
    }
}
