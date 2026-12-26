<fieldset class="space-y-2">
    <legend class="text-xs font-semibold text-gray-700">E-mails facultatifs</legend>
    @foreach(['newsletter' => 'Recevoir la newsletter de Prokejem et ses conseils', 'offers' => 'Recevoir les offres et promotions de Prokejem'] as $name => $label)
        <label class="flex items-start gap-2.5 cursor-pointer">
            <input type="checkbox" name="{{ $name }}" value="1" @checked(old($name) === '1') class="mt-0.5 w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
            <span class="text-xs text-gray-600">{{ $label }}</span>
        </label>
    @endforeach
    <p class="text-xs text-gray-500">Vous pourrez modifier chaque choix dans vos paramètres.</p>
</fieldset>
