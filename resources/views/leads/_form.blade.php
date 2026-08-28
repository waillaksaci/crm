<div>
    <x-input-label for="name" value="Name" />
    <x-text-input id="name" name="name" type="text" class="mt-1 block w-full"
        value="{{ old('name', $lead->name ?? '') }}" required autofocus />
    <x-input-error :messages="$errors->get('name')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="company" value="Company" />
    <x-text-input id="company" name="company" type="text" class="mt-1 block w-full"
        value="{{ old('company', $lead->company ?? '') }}" />
    <x-input-error :messages="$errors->get('company')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="email" value="Email" />
    <x-text-input id="email" name="email" type="email" class="mt-1 block w-full"
        value="{{ old('email', $lead->email ?? '') }}" />
    <x-input-error :messages="$errors->get('email')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="phone" value="Phone" />
    <x-text-input id="phone" name="phone" type="text" class="mt-1 block w-full"
        value="{{ old('phone', $lead->phone ?? '') }}" />
    <x-input-error :messages="$errors->get('phone')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="source" value="Source" />
    <x-text-input id="source" name="source" type="text" class="mt-1 block w-full"
        value="{{ old('source', $lead->source ?? '') }}" />
    <x-input-error :messages="$errors->get('source')" class="mt-2" />
</div>

<div class="mt-4">
    <x-input-label for="status" value="Status" />
    @php $status = old('status', $lead->status ?? 'new'); @endphp
    <select id="status" name="status"
        class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
        <option value="new" @selected($status === 'new')>New</option>
        <option value="contacted" @selected($status === 'contacted')>Contacted</option>
        <option value="qualified" @selected($status === 'qualified')>Qualified</option>
        <option value="unqualified" @selected($status === 'unqualified')>Unqualified</option>
    </select>
    <x-input-error :messages="$errors->get('status')" class="mt-2" />
</div>
