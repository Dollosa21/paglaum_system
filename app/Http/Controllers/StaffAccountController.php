<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\ApplicantAccount;
use Illuminate\Http\Request;

class StaffAccountController extends Controller
{
    public function index()
    {
        return response()->json([
            'data' => User::query()
                ->where('role', 'staff')
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role', 'is_active', 'created_at']),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:255|unique:user_accounts,email',
            'password' => 'required|string|min:12|confirmed',
        ]);
        if (ApplicantAccount::query()->where('email', mb_strtolower(trim($validated['email'])))->exists()) {
            return response()->json(['message' => 'That email address is already in use.'], 422);
        }

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => mb_strtolower(trim($validated['email'])),
            'password' => $validated['password'],
            'role' => 'staff',
            'is_active' => true,
        ]);

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'is_active' => $user->is_active,
            'created_at' => $user->created_at,
        ], 201);
    }

    public function update(Request $request, User $user)
    {
        abort_unless($user->role === 'staff', 404);

        $validated = $request->validate([
            'is_active' => 'required|boolean',
        ]);
        $user->update(['is_active' => $validated['is_active']]);

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'is_active' => $user->is_active,
        ]);
    }
}
