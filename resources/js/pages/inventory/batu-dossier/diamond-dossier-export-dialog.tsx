import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { DossierShapeOption } from '@/pages/inventory/batu-dossier/dossier-form-fields';

type DiamondStatus = 'available' | 'reserved' | 'used';

export type DiamondDossierExportValues = {
    search: string;
    status: '' | DiamondStatus;
    diamond_type: string;
    shape_id: string;
    supplier: string;
    duplicate_certificate: boolean;
    entry_date_from: string;
    entry_date_to: string;
    out_date_from: string;
    out_date_to: string;
    sort: string;
    direction: string;
};

type DiamondDossierExportErrors = Partial<
    Record<
        | 'entry_date_from'
        | 'entry_date_to'
        | 'out_date_from'
        | 'out_date_to',
        string
    >
>;

function validateExportValues(
    values: DiamondDossierExportValues,
): DiamondDossierExportErrors {
    const errors: DiamondDossierExportErrors = {};

    if (
        values.entry_date_from !== '' &&
        values.entry_date_to !== '' &&
        values.entry_date_to < values.entry_date_from
    ) {
        errors.entry_date_to =
            'Tanggal masuk sampai tidak boleh sebelum tanggal dari.';
    }

    if (
        values.out_date_from !== '' &&
        values.out_date_to !== '' &&
        values.out_date_to < values.out_date_from
    ) {
        errors.out_date_to =
            'Tanggal keluar sampai tidak boleh sebelum tanggal dari.';
    }

    return errors;
}

type DiamondDossierExportDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    initialValues: DiamondDossierExportValues;
    shapeOptions: DossierShapeOption[];
    diamondTypeOptions: DossierShapeOption[];
    supplierOptions: DossierShapeOption[];
    sortOptions: DossierShapeOption[];
    directionOptions: DossierShapeOption[];
    onSubmit: (values: DiamondDossierExportValues) => void;
};

const STATUS_OPTIONS: { value: '' | DiamondStatus; label: string }[] = [
    { value: '', label: 'Semua status' },
    { value: 'available', label: 'Tersedia' },
    { value: 'reserved', label: 'Reserved' },
    { value: 'used', label: 'Terpakai' },
];

const fieldSelectClassName =
    'flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';

export function DiamondDossierExportDialog({
    open,
    onOpenChange,
    initialValues,
    shapeOptions,
    diamondTypeOptions,
    supplierOptions,
    sortOptions,
    directionOptions,
    onSubmit,
}: DiamondDossierExportDialogProps) {
    const [values, setValues] = useState(initialValues);
    const [errors, setErrors] = useState<DiamondDossierExportErrors>({});

    useEffect(() => {
        if (open) {
            setValues(initialValues);
            setErrors({});
        }
    }, [open, initialValues]);

    const updateValue = <K extends keyof DiamondDossierExportValues>(
        field: K,
        value: DiamondDossierExportValues[K],
    ) => {
        setValues((current) => ({ ...current, [field]: value }));
        setErrors((current) => ({
            ...current,
            [field]: undefined,
            ...(field === 'entry_date_from'
                ? { entry_date_to: undefined }
                : {}),
            ...(field === 'out_date_from' ? { out_date_to: undefined } : {}),
        }));
    };

    const handleSubmit = () => {
        const nextErrors = validateExportValues(values);

        if (Object.keys(nextErrors).length > 0) {
            setErrors(nextErrors);

            return;
        }

        onSubmit(values);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Export stok batu dossier</DialogTitle>
                    <DialogDescription>
                        Pilih filter untuk data yang diekspor ke Excel. Filter
                        tabel di halaman tidak berubah.
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="dossier-export-search">Pencarian</Label>
                        <Input
                            id="dossier-export-search"
                            type="search"
                            value={values.search}
                            autoComplete="off"
                            placeholder="Kode, sertifikat, SPK, …"
                            onChange={(event) =>
                                updateValue('search', event.target.value)
                            }
                        />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="dossier-export-status">Status</Label>
                        <select
                            id="dossier-export-status"
                            className={fieldSelectClassName}
                            value={values.status}
                            onChange={(event) =>
                                updateValue(
                                    'status',
                                    event.target.value as '' | DiamondStatus,
                                )
                            }
                        >
                            {STATUS_OPTIONS.map((option) => (
                                <option
                                    key={option.value || 'all'}
                                    value={option.value}
                                >
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="dossier-export-type">Tipe batu</Label>
                        <select
                            id="dossier-export-type"
                            className={fieldSelectClassName}
                            value={values.diamond_type}
                            onChange={(event) =>
                                updateValue('diamond_type', event.target.value)
                            }
                        >
                            <option value="">Semua tipe</option>
                            {diamondTypeOptions.map((option) => (
                                <option
                                    key={option.value}
                                    value={option.value}
                                >
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="dossier-export-shape">Bentuk</Label>
                        <select
                            id="dossier-export-shape"
                            className={fieldSelectClassName}
                            value={values.shape_id}
                            onChange={(event) =>
                                updateValue('shape_id', event.target.value)
                            }
                        >
                            <option value="">Semua bentuk</option>
                            {shapeOptions.map((option) => (
                                <option
                                    key={option.value}
                                    value={option.value}
                                >
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="dossier-export-supplier">
                            Supplier
                        </Label>
                        <select
                            id="dossier-export-supplier"
                            className={fieldSelectClassName}
                            value={values.supplier}
                            onChange={(event) =>
                                updateValue('supplier', event.target.value)
                            }
                        >
                            <option value="">Semua supplier</option>
                            {supplierOptions.map((option) => (
                                <option
                                    key={option.value}
                                    value={option.value}
                                >
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <fieldset className="grid gap-3 border-0 p-0">
                        <legend className="text-sm font-medium">
                            Tanggal masuk
                        </legend>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="dossier-export-entry-from">
                                    Dari
                                </Label>
                                <Input
                                    id="dossier-export-entry-from"
                                    type="date"
                                    value={values.entry_date_from}
                                    onChange={(event) =>
                                        updateValue(
                                            'entry_date_from',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.entry_date_from} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="dossier-export-entry-to">
                                    Sampai
                                </Label>
                                <Input
                                    id="dossier-export-entry-to"
                                    type="date"
                                    value={values.entry_date_to}
                                    onChange={(event) =>
                                        updateValue(
                                            'entry_date_to',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.entry_date_to} />
                            </div>
                        </div>
                    </fieldset>

                    <fieldset className="grid gap-3 border-0 p-0">
                        <legend className="text-sm font-medium">
                            Tanggal keluar
                        </legend>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="dossier-export-out-from">
                                    Dari
                                </Label>
                                <Input
                                    id="dossier-export-out-from"
                                    type="date"
                                    value={values.out_date_from}
                                    onChange={(event) =>
                                        updateValue(
                                            'out_date_from',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.out_date_from} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="dossier-export-out-to">
                                    Sampai
                                </Label>
                                <Input
                                    id="dossier-export-out-to"
                                    type="date"
                                    value={values.out_date_to}
                                    onChange={(event) =>
                                        updateValue(
                                            'out_date_to',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.out_date_to} />
                            </div>
                        </div>
                    </fieldset>

                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="dossier-export-duplicate-certificate"
                            checked={values.duplicate_certificate}
                            onCheckedChange={(checked) =>
                                updateValue(
                                    'duplicate_certificate',
                                    checked === true,
                                )
                            }
                        />
                        <Label
                            htmlFor="dossier-export-duplicate-certificate"
                            className="font-normal"
                        >
                            Hanya sertifikat duplikat (Dossier)
                        </Label>
                    </div>

                    <div className="grid gap-2 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="dossier-export-sort">Urutkan</Label>
                            <select
                                id="dossier-export-sort"
                                className={fieldSelectClassName}
                                value={values.sort}
                                onChange={(event) =>
                                    updateValue('sort', event.target.value)
                                }
                            >
                                {sortOptions.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="dossier-export-direction">
                                Urutan
                            </Label>
                            <select
                                id="dossier-export-direction"
                                className={fieldSelectClassName}
                                value={values.direction}
                                onChange={(event) =>
                                    updateValue('direction', event.target.value)
                                }
                            >
                                {directionOptions.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>
                </div>

                <DialogFooter className="flex flex-row justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        Batal
                    </Button>
                    <Button type="button" onClick={handleSubmit}>
                        Export Excel
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}