<?php

/**
 * Separate location fields:
 *   - Province (text input with default Misamis Occidental)
 *   - Municipality (text input with default Panaon)
 *   - Barangay (select dropdown from reference list or locked input)
 *   - Purok (text input)
 *
 * Expected variables:
 *   $barangays (array)
 *   $selectedProvince, $selectedMunicipality, $selectedBarangay, $selectedPurok
 *   $inputClass (optional)
 *   $lockBarangay (optional string to freeze barangay)
 *   $purokRequired (bool, default true)
 *   $fieldPrefix (optional id prefix)
 */
if (!class_exists('Location')) {
    require_once dirname(__DIR__) . '/Classes/Location.php';
}

$inputClass = $inputClass ?? 'w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 py-3 px-4 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-700';
$labelClassLoc = $labelClass ?? 'block text-sm font-semibold text-slate-700 dark:text-slate-200 mb-1.5';
$selectedRegion = !empty($selectedRegion) ? $selectedRegion : (defined('Location::DEFAULT_REGION') ? Location::DEFAULT_REGION : 'Region X (Northern Mindanao)');
$selectedProvince = !empty($selectedProvince) ? $selectedProvince : Location::DEFAULT_PROVINCE;
$selectedMunicipality = !empty($selectedMunicipality) ? $selectedMunicipality : Location::DEFAULT_MUNICIPALITY;
$selectedBarangay = $selectedBarangay ?? '';
$selectedPurok = $selectedPurok ?? '';
$lockBarangay = $lockBarangay ?? null;
$purokRequired = $purokRequired ?? true;
$fieldPrefix = $fieldPrefix ?? '';
$barangays = $barangays ?? [];
$regionId = $fieldPrefix . 'region';
$provinceId = $fieldPrefix . 'province';
$municipalityId = $fieldPrefix . 'municipality';
$barangayId = $fieldPrefix . 'barangay';
$purokId = $fieldPrefix . 'purok';
?>
<div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4 location-cascade" data-barangays="<?php echo htmlspecialchars(json_encode(array_values($barangays)), ENT_QUOTES, 'UTF-8'); ?>">
    <div>
        <label class="<?php echo $labelClassLoc; ?>" for="<?php echo htmlspecialchars($regionId); ?>">Region <span class="text-red-600" aria-hidden="true">*</span></label>
        <input type="text" name="region" id="<?php echo htmlspecialchars($regionId); ?>" required value="<?php echo htmlspecialchars($selectedRegion); ?>" placeholder="Region X (Northern Mindanao)" class="<?php echo $inputClass; ?> loc-region">
    </div>
    <div>
        <label class="<?php echo $labelClassLoc; ?>" for="<?php echo htmlspecialchars($provinceId); ?>">Province <span class="text-red-600" aria-hidden="true">*</span></label>
        <input type="text" name="province" id="<?php echo htmlspecialchars($provinceId); ?>" required value="<?php echo htmlspecialchars($selectedProvince); ?>" placeholder="Misamis Occidental" class="<?php echo $inputClass; ?> loc-province">
    </div>
    <div>
        <label class="<?php echo $labelClassLoc; ?>" for="<?php echo htmlspecialchars($municipalityId); ?>">City / Municipality <span class="text-red-600" aria-hidden="true">*</span></label>
        <input type="text" name="municipality" id="<?php echo htmlspecialchars($municipalityId); ?>" required value="<?php echo htmlspecialchars($selectedMunicipality); ?>" placeholder="Panaon" class="<?php echo $inputClass; ?> loc-municipality">
    </div>
    <div>
        <label class="<?php echo $labelClassLoc; ?>" for="<?php echo htmlspecialchars($barangayId); ?>">Barangay <span class="text-red-600" aria-hidden="true">*</span></label>
        <?php if ($lockBarangay): ?>
            <input type="text" value="<?php echo htmlspecialchars($lockBarangay); ?>" disabled class="<?php echo $inputClass; ?>">
            <input type="hidden" name="barangay" value="<?php echo htmlspecialchars($lockBarangay); ?>">
        <?php else: ?>
            <select name="barangay" id="<?php echo htmlspecialchars($barangayId); ?>" required class="<?php echo $inputClass; ?> loc-barangay">
                <option value="">Select barangay</option>
                <?php foreach ($barangays as $barangayOption): ?>
                    <option value="<?php echo htmlspecialchars($barangayOption); ?>" <?php echo $selectedBarangay === $barangayOption ? 'selected' : ''; ?>><?php echo htmlspecialchars($barangayOption); ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
    </div>
    <div class="sm:col-span-2">
        <label class="<?php echo $labelClassLoc; ?>" for="<?php echo htmlspecialchars($purokId); ?>">Purok / Zone<?php if ($purokRequired): ?> <span class="text-red-600" aria-hidden="true">*</span><?php endif; ?></label>
        <input type="text" name="purok" id="<?php echo htmlspecialchars($purokId); ?>" maxlength="255" <?php echo $purokRequired ? 'required' : ''; ?> value="<?php echo htmlspecialchars($selectedPurok); ?>" placeholder="Enter purok or zone (e.g. Purok 1 / Zone 2)" class="<?php echo $inputClass; ?> loc-purok">
    </div>
</div>
