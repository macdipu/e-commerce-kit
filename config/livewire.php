<?php

use App\Http\Middleware\GuardTemporaryUploads;

/*
| Livewire settings that differ from the package defaults. Everything not
| listed here keeps Livewire's own default.
*/
return [

    /*
    | Files a visitor or staff member picks in a form are first uploaded to a
    | temporary folder. That folder must NOT be reachable from the web (the
    | "local" disk is storage/app/private), otherwise anyone could use the shop
    | as free file hosting. Each form then checks the file itself (pictures only).
    */
    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK', 'local'),
        // Every upload in E-Commerce Kit is a photo: anything else is refused before it is even stored
        // (App\Domain\Media\UploadRules; 8 MB, the browser shrinks photos first).
        'rules' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        'directory' => null,
        // Signed-in people only, a few files an hour for shoppers, never on an almost full disk.
        'middleware' => [GuardTemporaryUploads::class, 'throttle:30,1,livewire.upload'],
        'preview_mimes' => ['png', 'jpg', 'jpeg', 'webp'],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],

];
