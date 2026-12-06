@extends('admin.layout')

@section('title', 'Accounts')
@section('photo', 'opt/dnsc_gate.jpg')
@section('heading')<em>Accounts</em>@endsection
@section('sub', 'Student, scholar and provider accounts. You can delete a student account; scholar and provider accounts can only be deactivated, which blocks sign-in without deleting anything. Passwords and matching answers are never shown.')

@section('content')
@php
    $roles = \App\Http\Controllers\Admin\AdminController::ROLES;
    $filtered = $q !== '' || $scholarshipId || $campus;
@endphp

<div class="dash-section-head ac-head">
    <nav class="dash-seg" aria-label="Account type">
        @foreach ($roles as $key => $label)
            <a href="{{ route('admin.accounts', ['role' => $key]) }}" @if ($role === $key) aria-current="true" @endif>{{ $label }} ({{ (int) ($counts[$key] ?? 0) }})</a>
        @endforeach
    </nav>
</div>

{{-- Search (button right beside the box from 576px; under it on small phones), then the Scholars-only
     filters and the name order. The selects apply as soon as they change; <noscript> keeps an Apply button. --}}
<form class="ac-filters" method="GET" action="{{ route('admin.accounts') }}" role="search" aria-label="Find {{ strtolower($roles[$role]) }}">
    <input type="hidden" name="role" value="{{ $role }}">
    <div class="dash-field ac-search">
        <label for="q">Search</label>
        <div class="ac-search-row">
            <input id="q" name="q" type="search" value="{{ $q }}" placeholder="Name or e-mail" maxlength="100">
            <button type="submit" class="dash-btn is-soft"><i class="bi bi-search" aria-hidden="true"></i>Search</button>
        </div>
    </div>
    @if ($role === 'scholar')
        <div class="dash-field">
            <label for="f-scholarship">Scholarship</label>
            <select id="f-scholarship" name="scholarship" data-autosubmit>
                <option value="">All scholarships</option>
                @foreach ($scholarships as $s)
                    <option value="{{ $s->id }}" @selected($scholarshipId === $s->id)>{{ $s->shortName() }}: {{ $s->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="dash-field">
            <label for="f-campus">Campus</label>
            <select id="f-campus" name="campus" data-autosubmit>
                <option value="">All campuses</option>
                @foreach ($campuses as $c)
                    <option value="{{ $c }}" @selected($campus === $c)>{{ $c }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="dash-field ac-sort">
        <label for="f-sort">Sort</label>
        <select id="f-sort" name="sort" data-autosubmit>
            @foreach (\App\Http\Controllers\Admin\AdminController::NAME_SORTS as $key => $label)
                <option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <noscript><button type="submit" class="dash-btn">Apply</button></noscript>
    @if ($filtered)
        <a class="dash-btn is-soft ac-clear" href="{{ route('admin.accounts', ['role' => $role, 'sort' => $sort === 'name_asc' ? null : $sort]) }}"><i class="bi bi-x-lg" aria-hidden="true"></i>Clear filters</a>
    @endif
</form>

<div class="dash-table-wrap">
    {{-- is-many-cols: e-mails + action forms; stacked up to 66rem so it never scrolls sideways (2026-12-03). --}}
    <table class="dash-table is-many-cols">
        <caption class="visually-hidden">{{ $roles[$role] }}</caption>
        <thead>
            <tr>
                <th scope="col">Name</th>
                <th scope="col">E-mail</th>
                <th scope="col">{{ $role === 'scholar' ? 'Scholarships' : ($role === 'provider' ? 'Provider' : 'Joined') }}</th>
                <th scope="col">Status</th>
                <th scope="col">Actions</th>
            </tr>
        </thead>
        <tbody>
        @forelse ($users as $u)
            <tr>
                <td><strong>{{ $u->name }}</strong></td>
                <td>{{ $u->email }}</td>
                <td>
                    @if ($role === 'scholar')
                        {{ $u->scholars->map(fn ($s) => $s->scholarship?->shortName())->filter()->implode(', ') ?: '—' }}
                        @php $campusNames = $u->scholars->map(fn ($s) => $s->campusLabel())->filter()->unique(); @endphp
                        <br><small class="pv-muted">{{ $campusNames->implode(', ') ?: 'Campus not set' }}</small>
                        @if ($u->must_change_password)<br><small class="pv-muted">Has not changed the temporary password yet</small>@endif
                    @elseif ($role === 'provider')
                        {{ config('providers.accounts.'.$u->provider_key.'.name', $u->provider_key) }}
                    @else
                        {{ $u->created_at?->format('M j, Y') }}
                    @endif
                </td>
                <td><span class="dash-pill {{ $u->status === 'active' ? 'is-ok' : 'is-danger' }}">{{ $u->status === 'active' ? 'Active' : 'Deactivated' }}</span></td>
                {{-- Safe actions first; Deactivate sits apart below a dashed rule (.dash-danger-zone) and asks in
                     #confirm-deactivate first (public/js/bakr-admin-accounts.js). Without JavaScript the row's own
                     form is sent, as before. --}}
                <td>
                    <div class="pv-row-actions">
                        @if ($u->status === 'active')
                            <form method="POST" action="{{ route('admin.accounts.reset', $u->id) }}" data-busy="Sending the reset link…" data-busy-sub="E-mailing {{ $u->email }}">
                                @csrf
                                <button type="submit" class="dash-btn is-soft is-sm"><i class="bi bi-envelope" aria-hidden="true"></i>Send reset link</button>
                            </form>
                            @if ($role === 'student')
                                <div class="dash-danger-zone">
                                    <button type="button" class="dash-btn is-danger-soft is-sm" data-open-dialog="delete-acc-{{ $u->id }}"><i class="bi bi-trash3" aria-hidden="true"></i>Delete account</button>
                                </div>
                            @else
                            <div class="dash-danger-zone">
                                <form method="POST" action="{{ route('admin.accounts.status', $u->id) }}"
                                      data-deactivate-name="{{ $u->name }}" data-deactivate-email="{{ $u->email }}"
                                      @if ($role === 'provider') data-deactivate-org="{{ config('providers.accounts.'.$u->provider_key.'.name', $u->provider_key) }}" @endif>
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="inactive">
                                    <button type="submit" class="dash-btn is-danger-soft is-sm"><i class="bi bi-person-slash" aria-hidden="true"></i>Deactivate</button>
                                </form>
                            </div>
                            @endif
                        @else
                            <form method="POST" action="{{ route('admin.accounts.status', $u->id) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="active">
                                <button type="submit" class="dash-btn is-sm"><i class="bi bi-person-check" aria-hidden="true"></i>Reactivate</button>
                            </form>
                            @if ($role === 'student')
                                <div class="dash-danger-zone">
                                    <button type="button" class="dash-btn is-danger-soft is-sm" data-open-dialog="delete-acc-{{ $u->id }}"><i class="bi bi-trash3" aria-hidden="true"></i>Delete account</button>
                                </div>
                            @endif
                        @endif
                        @if ($role === 'student')
                            <dialog class="dash-dialog dash-confirm" id="delete-acc-{{ $u->id }}" aria-labelledby="delete-acc-title-{{ $u->id }}">
                                <form method="POST" action="{{ route('admin.accounts.destroy', $u->id) }}" data-busy="Deleting the account…">
                                    @csrf
                                    @method('DELETE')
                                    <div class="dash-dialog-body">
                                        <span class="dash-confirm-icon" aria-hidden="true"><i class="bi bi-trash3"></i></span>
                                        <h2 id="delete-acc-title-{{ $u->id }}">Delete {{ $u->name }}?</h2>
                                        <p class="ac-confirm-email">{{ $u->email }}</p>
                                        <p>The student account, matching answers and results are removed for good and they are signed out now. This can't be undone.</p>
                                    </div>
                                    <div class="dash-dialog-foot">
                                        <button type="button" class="dash-btn is-soft" data-close-dialog autofocus>Cancel</button>
                                        <button type="submit" class="dash-btn is-danger"><i class="bi bi-trash3" aria-hidden="true"></i>Delete</button>
                                    </div>
                                </form>
                            </dialog>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="dash-empty"><i class="bi bi-people" aria-hidden="true"></i>No {{ strtolower($roles[$role]) }} {{ $filtered ? 'match these filters' : 'yet' }}.</div></td></tr>
        @endforelse
        </tbody>
    </table>
</div>
{{ $users->links('pagination::bootstrap-5') }}

{{-- Deactivate: the same red confirmation as Terminate / Sign out (owner, 2026-12-03). Every row's Deactivate
     fills in that account's name, e-mail (and provider) and form action. Cancel takes the focus, so Enter or a
     double tap never deactivates; a provider account (a whole office's portal) also needs the tick box. --}}
@if ($role !== 'student' && $users->contains(fn ($u) => $u->status === 'active'))
<dialog class="dash-dialog dash-confirm ac-confirm" id="confirm-deactivate" aria-labelledby="deactivate-title" aria-describedby="deactivate-text">
    <form method="POST" action="" data-deactivate-form data-busy="Deactivating the account…" data-busy-sub="Signing them out of BAKR">
        @csrf
        @method('PATCH')
        <input type="hidden" name="status" value="inactive">
        <div class="dash-dialog-body">
            <span class="dash-confirm-icon" aria-hidden="true"><i class="bi bi-person-slash"></i></span>
            <h2 id="deactivate-title">Deactivate <span data-deactivate-who>this account</span>?</h2>
            <p class="ac-confirm-email" data-deactivate-email></p>
            <p id="deactivate-text">
                @if ($role === 'provider')
                    Nobody can sign in to the <strong data-deactivate-org>provider</strong> portal until you reactivate it, so no one can manage its scholars, maintaining documents or stipends.
                @elseif ($role === 'scholar')
                    They can't sign in to upload maintaining documents or see their stipends until you reactivate the account.
                @else
                    They can't sign in to see their matches until you reactivate the account.
                @endif
                Nothing is deleted, and anyone signed in with it is signed out now.
            </p>
            @if ($role === 'provider')
                <label class="ac-confirm-check">
                    <input type="checkbox" name="understood" value="1" required data-deactivate-check>
                    <span>I understand this locks the whole <span data-deactivate-org>provider</span> portal.</span>
                </label>
            @endif
        </div>
        <div class="dash-dialog-foot">
            <button type="button" class="dash-btn is-soft" data-close-dialog data-deactivate-cancel>Cancel</button>
            <button type="submit" class="dash-btn is-danger" data-deactivate-go><i class="bi bi-person-slash" aria-hidden="true"></i>Deactivate</button>
        </div>
    </form>
</dialog>
@endif

@push('scripts')
    <script src="{{ asset('js/bakr-admin-accounts.js') }}" defer></script>
@endpush

<p class="pv-muted pv-gap">
    @if ($role === 'scholar')
        Scholar accounts are created by providers when they add a scholar. Their details are managed by that provider.
    @elseif ($role === 'provider')
        Provider accounts are created by contacting BAKR.
    @else
        Students create their own accounts to use matching.
    @endif
</p>
@endsection
