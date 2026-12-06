<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContactMessageRequest;
use App\Services\ContactMessageService;

/** Public Contact page: shows approved public feedback and saves + e-mails messages to the BAKR team. */
class ContactController extends Controller
{
    /** Shows the Contact page (approved feedback is shown on the homepage only, owner 2026-12-06). */
    public function show()
    {
        return view('contact');
    }

    /**
     * Saves a contact message and e-mails it to the BAKR team (ContactMessageService).
     * A filled-in honeypot field ("website") means a bot: the page answers as if it worked but stores nothing.
     */
    public function store(ContactMessageRequest $request, ContactMessageService $messages)
    {
        $back = redirect()->to(url('contact').'#message');

        // Honeypot filled in: a bot. Look successful, store nothing.
        if ($request->filled('website')) {
            return $back->with('contact_sent', true);
        }

        $messages->record($request->validated(), $request->boolean('share_publicly'));

        return $back->with('contact_sent', true);
    }
}
