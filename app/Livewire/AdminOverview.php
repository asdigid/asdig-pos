<?php

namespace App\Livewire;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class AdminOverview extends Component
{
    public function render(): View
    {
        Gate::authorize('administer-pos');

        return view('livewire.admin-overview', ['userCount' => User::count()]);
    }
}
