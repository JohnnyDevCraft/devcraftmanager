<x-layouts::auth :title="__('Authorize application')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Authorize :app', ['app' => $client->name])"
            :description="__(':app is requesting permission to access your DevCraft Manager account.', ['app' => $client->name])"
        />

        @if (count($scopes) > 0)
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:heading size="sm" class="mb-2">{{ __('This application will be able to:') }}</flux:heading>
                <ul class="list-disc space-y-1 ps-5 text-sm text-zinc-600 dark:text-zinc-400">
                    @foreach ($scopes as $scope)
                        <li>{{ $scope->description }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="flex gap-3">
            <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="flex-1">
                @csrf
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <flux:button type="submit" variant="primary" class="w-full">{{ __('Authorize') }}</flux:button>
            </form>

            <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="flex-1">
                @csrf
                @method('DELETE')
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <flux:button type="submit" variant="outline" class="w-full">{{ __('Deny') }}</flux:button>
            </form>
        </div>
    </div>
</x-layouts::auth>
