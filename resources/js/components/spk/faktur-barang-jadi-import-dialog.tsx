import { router } from '@inertiajs/react';
import excelAttachmentIcon from '@ui5/webcomponents-icons/dist/excel-attachment.js';
import { MessageStrip } from '@ui5/webcomponents-react/MessageStrip';
import { Icon } from '@ui5/webcomponents-react/Icon';
import { useState } from 'react';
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
import { importTemplate } from '@/routes/faktur-barang-jadi';
import {
    confirm as confirmFakturBarangJadiImport,
    preview as previewFakturBarangJadiImport,
} from '@/routes/faktur-barang-jadi/import';

type FakturBarangJadiImportDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

type PreviewReceiptItem = {
    spkNo: string;
    plu: string | null;
    lastWeight: string | null;
};

type PreviewSkippedItem = {
    spkNo: string;
    plu: string | null;
};

type PreviewReceipt = {
    docNo: string;
    tanggal: string;
    dari: string;
    untuk: string;
    items: PreviewReceiptItem[];
    skippedItems: PreviewSkippedItem[];
};

type PreviewErrorRow = {
    row: number;
    messages: string[];
};

type PreviewSuccess = {
    valid: true;
    previewToken: string;
    summary: {
        receiptCount: number;
        spkCount: number;
        skippedSpkCount: number;
    };
    receipts: PreviewReceipt[];
};

type PreviewFailure = {
    valid: false;
    errors: PreviewErrorRow[];
};

type ImportStep = 'upload' | 'preview';

function readXsrfToken(): string {
    const row = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));

    if (!row) {
        return '';
    }

    return decodeURIComponent(row.slice('XSRF-TOKEN='.length));
}

function displayValue(value: string | null | undefined): string {
    const text = value?.trim() ?? '';

    return text !== '' ? text : '—';
}

export function FakturBarangJadiImportDialog({
    open,
    onOpenChange,
}: FakturBarangJadiImportDialogProps) {
    const [inputKey, setInputKey] = useState(0);
    const [step, setStep] = useState<ImportStep>('upload');
    const [selectedFile, setSelectedFile] = useState<File | null>(null);
    const [previewLoading, setPreviewLoading] = useState(false);
    const [confirmLoading, setConfirmLoading] = useState(false);
    const [previewData, setPreviewData] = useState<PreviewSuccess | null>(
        null,
    );
    const [previewErrors, setPreviewErrors] = useState<PreviewErrorRow[]>([]);
    const [fileError, setFileError] = useState<string | null>(null);
    const [requestError, setRequestError] = useState<string | null>(null);

    const resetState = () => {
        setStep('upload');
        setSelectedFile(null);
        setPreviewData(null);
        setPreviewErrors([]);
        setFileError(null);
        setRequestError(null);
        setPreviewLoading(false);
        setConfirmLoading(false);
        setInputKey((current) => current + 1);
    };

    const downloadTemplate = () => {
        window.location.href = importTemplate.url();
    };

    const runPreview = async () => {
        if (!selectedFile) {
            setFileError('File Excel wajib diunggah.');

            return;
        }

        setPreviewLoading(true);
        setFileError(null);
        setRequestError(null);
        setPreviewErrors([]);
        setPreviewData(null);

        const formData = new FormData();
        formData.append('file', selectedFile);

        try {
            const response = await fetch(previewFakturBarangJadiImport.url(), {
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': readXsrfToken(),
                },
            });

            const payload = (await response.json()) as
                | PreviewSuccess
                | PreviewFailure
                | { message?: string; errors?: { file?: string[] } };

            if (!response.ok) {
                if ('errors' in payload && payload.errors?.file?.[0]) {
                    setFileError(payload.errors.file[0]);
                } else if ('valid' in payload && payload.valid === false) {
                    setPreviewErrors(payload.errors);
                    setStep('preview');
                } else {
                    setRequestError(
                        'Gagal memuat pratinjau. Periksa file Excel lalu coba lagi.',
                    );
                }

                return;
            }

            if (!('valid' in payload) || payload.valid !== true) {
                setRequestError('Respons pratinjau tidak valid.');

                return;
            }

            setPreviewData(payload);
            setStep('preview');
        } catch {
            setRequestError('Gagal memuat pratinjau. Periksa koneksi lalu coba lagi.');
        } finally {
            setPreviewLoading(false);
        }
    };

    const runConfirm = () => {
        if (!previewData?.previewToken) {
            return;
        }

        setConfirmLoading(true);

        router.post(
            confirmFakturBarangJadiImport.url(),
            { preview_token: previewData.previewToken },
            {
                preserveScroll: true,
                onSuccess: () => {
                    resetState();
                    onOpenChange(false);
                },
                onFinish: () => {
                    setConfirmLoading(false);
                },
            },
        );
    };

    const summaryText =
        previewData !== null
            ? `${previewData.summary.receiptCount} faktur, ${previewData.summary.spkCount} SPK${
                  previewData.summary.skippedSpkCount > 0
                      ? `, ${previewData.summary.skippedSpkCount} SPK dilewati (hanya inventori diperbarui)`
                      : ''
              }`
            : '';

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                if (!nextOpen) {
                    resetState();
                }

                onOpenChange(nextOpen);
            }}
        >
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-[72rem]">
                <DialogHeader>
                    <DialogTitle>Import faktur barang jadi</DialogTitle>
                    <DialogDescription>
                        Unggah file Excel sesuai template, periksa pratinjau,
                        lalu simpan. Satu faktur bisa berisi banyak baris SPK
                        dengan header yang sama, atau gunakan kolom No Faktur
                        untuk mengelompokkan.
                    </DialogDescription>
                </DialogHeader>

                {step === 'upload' ? (
                    <div className="grid gap-4">
                        <div className="grid gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                className="justify-start gap-2"
                                onClick={downloadTemplate}
                            >
                                <Icon
                                    name={excelAttachmentIcon}
                                    mode="Decorative"
                                />
                                Unduh template Excel
                            </Button>
                            <p className="text-muted-foreground text-sm">
                                Wajib: Tanggal, Dari, Untuk, No SPK, Berat Akhir
                                Barang Jadi (Emas + Batu). Opsional: No Faktur,
                                PLU, Diserahkan Oleh, Diketahui Oleh, Diterima
                                Oleh. Import menandai faktur{' '}
                                <span className="font-medium">selesai</span>{' '}
                                (diterima) dan memperbarui lokasi SPK ke kolom
                                Untuk.
                            </p>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="faktur-bj-import-file">
                                File Excel
                            </Label>
                            <Input
                                id="faktur-bj-import-file"
                                key={inputKey}
                                type="file"
                                accept=".xlsx,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel"
                                disabled={previewLoading}
                                onChange={(event) => {
                                    const file =
                                        event.target.files?.[0] ?? null;
                                    setSelectedFile(file);
                                    setFileError(null);
                                }}
                            />
                            <InputError message={fileError ?? undefined} />
                        </div>

                        {requestError !== null ? (
                            <MessageStrip design="Negative" hideCloseButton>
                                {requestError}
                            </MessageStrip>
                        ) : null}

                        <DialogFooter className="flex flex-row justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={previewLoading}
                                onClick={() => onOpenChange(false)}
                            >
                                Batal
                            </Button>
                            <Button
                                type="button"
                                disabled={previewLoading || !selectedFile}
                                onClick={() => {
                                    void runPreview();
                                }}
                            >
                                {previewLoading ? 'Memuat pratinjau…' : 'Pratinjau'}
                            </Button>
                        </DialogFooter>
                    </div>
                ) : (
                    <div className="grid gap-4">
                        {previewErrors.length > 0 ? (
                            <MessageStrip design="Negative" hideCloseButton>
                                Perbaiki baris berikut pada file Excel lalu
                                unggah ulang.
                            </MessageStrip>
                        ) : previewData !== null ? (
                            <MessageStrip design="Information" hideCloseButton>
                                Pratinjau siap disimpan: {summaryText}.
                            </MessageStrip>
                        ) : null}

                        {previewErrors.length > 0 ? (
                            <ul className="text-destructive list-disc space-y-1 pl-5 text-sm">
                                {previewErrors.map((error) => (
                                    <li key={error.row}>
                                        Baris {error.row}:{' '}
                                        {error.messages.join(' ')}
                                    </li>
                                ))}
                            </ul>
                        ) : null}

                        {previewData?.receipts.map((receipt, index) => (
                            <div
                                key={`${receipt.docNo}-${receipt.tanggal}-${index}`}
                                className="rounded-md border"
                            >
                                <div className="bg-muted/40 grid gap-1 border-b p-3 text-sm">
                                    <p>
                                        <span className="font-medium">
                                            No faktur:
                                        </span>{' '}
                                        {receipt.docNo}
                                    </p>
                                    <p>
                                        <span className="font-medium">
                                            Tanggal:
                                        </span>{' '}
                                        {receipt.tanggal}
                                        {' · '}
                                        <span className="font-medium">Dari:</span>{' '}
                                        {receipt.dari}
                                        {' · '}
                                        <span className="font-medium">
                                            Untuk:
                                        </span>{' '}
                                        {receipt.untuk}
                                    </p>
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b text-left">
                                                <th className="p-2 font-medium">
                                                    No SPK
                                                </th>
                                                <th className="p-2 font-medium">
                                                    PLU
                                                </th>
                                                <th className="p-2 font-medium">
                                                    Berat akhir
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {receipt.items.map((item, itemIndex) => (
                                                <tr
                                                    key={`${item.spkNo}-${item.plu ?? ''}-${itemIndex}`}
                                                    className="border-b last:border-b-0"
                                                >
                                                    <td className="p-2">
                                                        {item.spkNo}
                                                    </td>
                                                    <td className="p-2">
                                                        {displayValue(item.plu)}
                                                    </td>
                                                    <td className="p-2">
                                                        {displayValue(
                                                            item.lastWeight,
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                {receipt.skippedItems.length > 0 ? (
                                    <div className="border-t p-3 text-sm">
                                        <p className="text-muted-foreground mb-1">
                                            Dilewati (sudah ada di faktur aktif
                                            dengan tanggal lebih baru, hanya
                                            inventori diperbarui):
                                        </p>
                                        <ul className="list-disc pl-5">
                                            {receipt.skippedItems.map(
                                                (item, itemIndex) => (
                                                    <li
                                                        key={`${item.spkNo}-${item.plu ?? ''}-${itemIndex}`}
                                                    >
                                                        {item.spkNo} · PLU{' '}
                                                        {displayValue(item.plu)}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </div>
                                ) : null}
                            </div>
                        ))}

                        <DialogFooter className="flex flex-row justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={confirmLoading}
                                onClick={() => onOpenChange(false)}
                            >
                                Batal
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={confirmLoading}
                                onClick={() => {
                                    setStep('upload');
                                    setPreviewData(null);
                                    setPreviewErrors([]);
                                }}
                            >
                                Kembali
                            </Button>
                            <Button
                                type="button"
                                disabled={
                                    confirmLoading ||
                                    previewData === null ||
                                    previewErrors.length > 0
                                }
                                onClick={runConfirm}
                            >
                                {confirmLoading ? 'Menyimpan…' : 'Simpan'}
                            </Button>
                        </DialogFooter>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}