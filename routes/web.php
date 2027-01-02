<?php

use App\Http\Controllers\ChatController;
use App\Http\Controllers\InstructionController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware('auth')->group(function () {
    Route::get('/mes-instructions', [InstructionController::class, 'edit'])->name('instructions.edit');
    Route::put('/mes-instructions', [InstructionController::class, 'update'])->name('instructions.update');
    Route::get('/chat', [ChatController::class, 'show'])->name('chat');
    Route::get('/chat/{conversation}', [ChatController::class, 'show'])->name('conversations.show');
    Route::post('/conversations', [ChatController::class, 'store'])->name('conversations.store');
    Route::post('/messages/{conversation?}', [ChatController::class, 'ask'])->name('messages.store');
    Route::post('/chat/{conversation}/reponse/{message}', [ChatController::class, 'stream'])->name('messages.stream');
});

require __DIR__.'/settings.php';
