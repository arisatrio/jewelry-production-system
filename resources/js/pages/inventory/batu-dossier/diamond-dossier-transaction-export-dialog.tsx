import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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

type DossierEventType = 'entry' | 'out';

export type DiamondDossierTransactionExportValues = {
    search: string;
    event_type: '' | DossierEventType;
    entry_date_from: string;
    entry_date_to: string;
    out_date_from: string;
    out_date_to: string;
};

type DiamondDossierTransactionExportErrors = Partial<
    Record<
        | 'entry_date_from'
        | 'entry_date_to'
        | 'out_date_from'
        | 'out_date_to',
        string
    >
>;

const EVENT_TYPE_OPTIONS: {
    value: '' | DossierEventType;
    label: string;
}[] = [
    { value: '', label: 'Semua jenis' },
    { value: 'entry', label: 'Penambahan' },
    { value: 'out', label: 'Pemakaian' },
];

const fieldSelectClassName =
    'flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';

function validateExportValues(
    values: DiamondDossierTransactionExportValues,
): DiamondDossierTransactionExportErrors {
    const errors: DiamondDossierTransactionExportErrors = {};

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

type DiamondDossierTransactionExportDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    initialValues: DiamondDossierTransactionExportValues;
    onSubmit: (values: DiamondDossierTransactionExportValues) => void;
};

export function DiamondDossierTransactionExportDialog({
    open,
    onOpenChange,
    initialValues,
    onSubmit,
}: DiamondDossierTransactionExportDialogProps) {
    const [values, setValues] = useState(initialValues);
    const [errors, setErrors] = useState<DiamondDossierTransactionExportErrors>(
        {},
    );

    useEffect(() => {
        if (open) {
            setValues(initialValues);
            setErrors({});
        }
    }, [open, initialValues]);

    const updateValue = <K extends keyof DiamondDossierTransactionExportValues>(
        field: K,
        value: DiamondDossierTransactionExportValues[K],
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
                    <DialogTitle>Export log transaksi batu dossier</DialogTitle>
                    <DialogDescription>
                        Pilih filter untuk data yang diekspor ke Excel. Filter
                        tabel di halaman tidak berubah.
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="dossier-tx-export-search">
                            Pencarian
                        </Label>
                        <Input
                            id="dossier-tx-export-search"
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
                        <Label htmlFor="dossier-tx-export-event-type">
                            Jenis
                        </Label>
                        <select
                            id="dossier-tx-export-event-type"
                            className={fieldSelectClassName}
                            value={values.event_type}
                            onChange={(event) =>
                                updateValue(
                                    'event_type',
                                    event.target.value as '' | DossierEventType,
                                )
                            }
                        >
                            {EVENT_TYPE_OPTIONS.map((option) => (
                                <option
                                    key={option.value || 'all'}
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
                        <p className="text-muted-foreground text-xs">
                            Memfilter baris penambahan berdasarkan tanggal
                            masuk batu.
                        </p>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="dossier-tx-export-entry-from">
                                    Dari
                                </Label>
                                <Input
                                    id="dossier-tx-export-entry-from"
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
                                <Label htmlFor="dossier-tx-export-entry-to">
                                    Sampai
                                </Label>
                                <Input
                                    id="dossier-tx-export-entry-to"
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
                        <p className="text-muted-foreground text-xs">
                            Memfilter baris pemakaian berdasarkan tanggal
                            keluar batu.
                        </p>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="dossier-tx-export-out-from">
                                    Dari
                                </Label>
                                <Input
                                    id="dossier-tx-export-out-from"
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
                                <Label htmlFor="dossier-tx-export-out-to">
                                    Sampai
                                </Label>
                                <Input
                                    id="dossier-tx-export-out-to"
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