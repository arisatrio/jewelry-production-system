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

type MicroEventType = 'entry' | 'out';

export type MicroStoneTransactionExportValues = {
    search: string;
    event_type: '' | MicroEventType;
    date_from: string;
    date_to: string;
    sort: string;
    direction: string;
};

type MicroStoneTransactionExportErrors = Partial<
    Record<'date_from' | 'date_to', string>
>;

type SortOption = {
    value: string;
    label: string;
};

const EVENT_TYPE_OPTIONS: {
    value: '' | MicroEventType;
    label: string;
}[] = [
    { value: '', label: 'Semua jenis' },
    { value: 'entry', label: 'Penambahan' },
    { value: 'out', label: 'Pemakaian' },
];

const fieldSelectClassName =
    'flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';

function validateExportValues(
    values: MicroStoneTransactionExportValues,
): MicroStoneTransactionExportErrors {
    const errors: MicroStoneTransactionExportErrors = {};

    if (
        values.date_from !== '' &&
        values.date_to !== '' &&
        values.date_to < values.date_from
    ) {
        errors.date_to =
            'Tanggal sampai tidak boleh sebelum tanggal dari.';
    }

    return errors;
}

type MicroStoneTransactionExportDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    initialValues: MicroStoneTransactionExportValues;
    sortOptions: SortOption[];
    directionOptions: SortOption[];
    onSubmit: (values: MicroStoneTransactionExportValues) => void;
};

export function MicroStoneTransactionExportDialog({
    open,
    onOpenChange,
    initialValues,
    sortOptions,
    directionOptions,
    onSubmit,
}: MicroStoneTransactionExportDialogProps) {
    const [values, setValues] = useState(initialValues);
    const [errors, setErrors] = useState<MicroStoneTransactionExportErrors>({});

    useEffect(() => {
        if (open) {
            setValues(initialValues);
            setErrors({});
        }
    }, [open, initialValues]);

    const updateValue = <K extends keyof MicroStoneTransactionExportValues>(
        field: K,
        value: MicroStoneTransactionExportValues[K],
    ) => {
        setValues((current) => ({ ...current, [field]: value }));
        setErrors((current) => ({
            ...current,
            [field]: undefined,
            ...(field === 'date_from' ? { date_to: undefined } : {}),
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
                    <DialogTitle>Export log transaksi batu mikro</DialogTitle>
                    <DialogDescription>
                        Pilih filter untuk data yang diekspor ke Excel. Filter
                        tabel di halaman tidak berubah.
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="micro-tx-export-search">Pencarian</Label>
                        <Input
                            id="micro-tx-export-search"
                            type="search"
                            value={values.search}
                            autoComplete="off"
                            placeholder="Nama batu, no. SPK, …"
                            onChange={(event) =>
                                updateValue('search', event.target.value)
                            }
                        />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="micro-tx-export-event-type">Jenis</Label>
                        <select
                            id="micro-tx-export-event-type"
                            className={fieldSelectClassName}
                            value={values.event_type}
                            onChange={(event) =>
                                updateValue(
                                    'event_type',
                                    event.target.value as '' | MicroEventType,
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
                            Tanggal transaksi
                        </legend>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="micro-tx-export-date-from">
                                    Dari
                                </Label>
                                <Input
                                    id="micro-tx-export-date-from"
                                    type="date"
                                    value={values.date_from}
                                    onChange={(event) =>
                                        updateValue(
                                            'date_from',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.date_from} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="micro-tx-export-date-to">
                                    Sampai
                                </Label>
                                <Input
                                    id="micro-tx-export-date-to"
                                    type="date"
                                    value={values.date_to}
                                    onChange={(event) =>
                                        updateValue(
                                            'date_to',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.date_to} />
                            </div>
                        </div>
                    </fieldset>

                    <div className="grid gap-2 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="micro-tx-export-sort">Urutkan</Label>
                            <select
                                id="micro-tx-export-sort"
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
                            <Label htmlFor="micro-tx-export-direction">
                                Urutan
                            </Label>
                            <select
                                id="micro-tx-export-direction"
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