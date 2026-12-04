import { Head, useForm } from '@inertiajs/react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { update } from '@/routes/master-data/diamond-crt-matrix';

type MatrixRow = {
    crtMin: string;
    crtMax: string;
};

type DiamondCrtMatrixEditProps = {
    rows: MatrixRow[];
    lastUpdate: { by: string | null; at: string } | null;
};

type MatrixFormRow = {
    uid: string;
    crt_min: string;
    crt_max: string;
};

type MatrixFormData = {
    rows: MatrixFormRow[];
};

export default function DiamondCrtMatrixEdit({
    rows,
    lastUpdate,
}: DiamondCrtMatrixEditProps) {
    const uidCounter = useRef(0);
    const nextUid = (): string => {
        uidCounter.current += 1;

        return `row-${uidCounter.current}`;
    };

    const form = useForm<MatrixFormData>({
        rows: rows.map((row, index) => ({
            uid: `saved-${index}`,
            crt_min: row.crtMin,
            crt_max: row.crtMax,
        })),
    });

    const updateRow = (
        index: number,
        field: 'crt_min' | 'crt_max',
        value: string,
    ): void => {
        form.setData(
            'rows',
            form.data.rows.map((row, rowIndex) =>
                rowIndex === index ? { ...row, [field]: value } : row,
            ),
        );
    };

    const addRange = (): void => {
        form.setData('rows', [
            ...form.data.rows,
            { uid: nextUid(), crt_min: '', crt_max: '' },
        ]);
    };

    const removeRange = (index: number): void => {
        form.setData(
            'rows',
            form.data.rows.filter((_, rowIndex) => rowIndex !== index),
        );
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        form.put(update.url(), {
            preserveScroll: true,
            onSuccess: () => form.setDefaults(),
        });
    };

    return (
        <>
            <Head title="Matrix CRT Dossier" />
            <div className="masterDataPage">
                <div className="masterDataHeader">
                    <div>
                        <h1 className="masterDataTitle">Matrix CRT Dossier</h1>
                        <p className="masterDataSubtitle">
                            Atur range CRT (min–max) batu dossier. Range yang
                            sama berlaku untuk semua shape diamond.
                            {lastUpdate
                                ? ` Terakhir diubah ${lastUpdate.at}${lastUpdate.by ? ` · ${lastUpdate.by}` : ''}.`
                                : ''}
                        </p>
                    </div>
                </div>

                <div className="spkTableCard">
                    <form onSubmit={handleSubmit}>
                        <div className="spkTableToolbar">
                            <div className="spkTableToolbarLeft">
                                <span className="masterDataSubtitle">
                                    <strong>{form.data.rows.length}</strong>{' '}
                                    range CRT
                                </span>
                            </div>
                            <div className="spkTableToolbarRight">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={addRange}
                                >
                                    Tambah range
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={form.processing || !form.isDirty}
                                    onClick={() => {
                                        form.reset();
                                        form.clearErrors();
                                    }}
                                >
                                    Batalkan
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={form.processing || !form.isDirty}
                                >
                                    {form.processing
                                        ? 'Menyimpan...'
                                        : 'Simpan Matrix'}
                                </Button>
                            </div>
                        </div>

                        <InputError message={form.errors.rows} />

                        <div className="spkTableScroll">
                            <table className="spkTable masterDataTable">
                                <thead>
                                    <tr>
                                        <th>No</th>
                                        <th>CRT Min</th>
                                        <th>CRT Max</th>
                                        <th className="spkTableActionCol">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {form.data.rows.length === 0 ? (
                                        <tr>
                                            <td colSpan={4}>
                                                Belum ada range CRT. Tambahkan
                                                range terlebih dahulu.
                                            </td>
                                        </tr>
                                    ) : (
                                        form.data.rows.map((row, index) => {
                                            const minError =
                                                form.errors[
                                                    `rows.${index}.crt_min`
                                                ];
                                            const maxError =
                                                form.errors[
                                                    `rows.${index}.crt_max`
                                                ];

                                            return (
                                                <tr key={row.uid}>
                                                    <td>{index + 1}</td>
                                                    <td>
                                                        <Input
                                                            type="number"
                                                            min={0}
                                                            step={0.001}
                                                            required
                                                            className="masterDataSearch"
                                                            value={row.crt_min}
                                                            onChange={(event) =>
                                                                updateRow(
                                                                    index,
                                                                    'crt_min',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            aria-label={`CRT min range ${index + 1}`}
                                                        />
                                                        <InputError
                                                            message={minError}
                                                        />
                                                    </td>
                                                    <td>
                                                        <Input
                                                            type="number"
                                                            min={0}
                                                            step={0.001}
                                                            required
                                                            className="masterDataSearch"
                                                            value={row.crt_max}
                                                            onChange={(event) =>
                                                                updateRow(
                                                                    index,
                                                                    'crt_max',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            aria-label={`CRT max range ${index + 1}`}
                                                        />
                                                        <InputError
                                                            message={maxError}
                                                        />
                                                    </td>
                                                    <td>
                                                        <button
                                                            type="button"
                                                            className="masterDataDangerBtn"
                                                            onClick={() =>
                                                                removeRange(
                                                                    index,
                                                                )
                                                            }
                                                        >
                                                            Hapus
                                                        </button>
                                                    </td>
                                                </tr>
                                            );
                                        })
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </form>
                </div>
            </div>
        </>
    );
}

DiamondCrtMatrixEdit.layout = {
    activeMenu: 'Matrix CRT Dossier',
    pageTitle: 'Matrix CRT Dossier',
};