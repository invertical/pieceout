<?php

namespace App\Http\Controllers;

use App\Models\User;

class ProfileController extends Controller
{
    public function show(User $user)
    {
        $tiles = $user->addedTiles()->whereNotNull('added_at')->whereNotNull('image_path')
            ->whereHas('project', fn ($q) => $q->where('is_listed', true))
            ->with('project:id,slug,title')->orderByDesc('added_at')->paginate(48);

        return view('people.show', ['person' => $user, 'tiles' => $tiles]);
    }
}
