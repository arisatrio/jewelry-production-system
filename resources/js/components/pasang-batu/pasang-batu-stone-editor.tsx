import { Button } from '@ui5/webcomponents-react/Button';
import { Input } from '@ui5/webcomponents-react/Input';
import { Option } from '@ui5/webcomponents-react/Option';
import { Select } from '@ui5/webcomponents-react/Select';
import { Text } from '@ui5/webcomponents-react/Text';
import { useState, type ReactNode } from 'react';
import {
    displayCell,
    displayCrt,
    displayStoneWithNotes,
} from '@/components/pasang-batu/pasang-batu-stone-tables';

export type PasangBatuStoneOption = {
    value: string;
    label: string;
    stock?: string;
    description?: string;
};

export type PasangBatuDiamondOption = PasangBatuStoneOption & {
    code: string | null;
    diamondType: string | null;
    shape: string | null;
    certificate: string | null;
    crt: string | null;
};

export type SettingStoneLine = {
    key: string;
    stone_id: string;
    pcs: string;
    crt: string;
    notes: string;
};

export type DiamondLine = {
    key: string;
    batch_key: string;
    diamond_id: string;
};

export type PasangBatuMountedDisposition = 'pending' | 'terpasang' | 'return';

export type MountedStoneLine = {
    key: string;
    batch_key: string;
    diamond_code: string;
    shape_id: string;
    pcs: string;
    crt: string;
    size: string;
    disposition: PasangBatuMountedDisposition;
};

type PasangBatuStoneEditorProps = {
    stoneOptions: PasangBatuStoneOption[];
    shapeOptions: PasangBatuStoneOption[];
    diamondOptions: PasangBatuDiamondOption[];
    settingStones: SettingStoneLine[];
    returnStones: SettingStoneLine[];
    diamonds: DiamondLine[];
    mountedStones: MountedStoneLine[];
    errors: Record<string, string>;
    onSettingChange: (lines: SettingStoneLine[]) => void;
    onReturnChange: (lines: SettingStoneLine[]) => void;
    onDiamondsChange: (lines: DiamondLine[]) => void;
    onMountedChange: (lines: MountedStoneLine[]) => void;
};

type SettingStoneDraft = {
    stoneId: string;
    pcs: string;
    crt: string;
    notes: string;
};

const emptySettingStoneDraft: SettingStoneDraft = {
    stoneId: '',
    pcs: '',
    crt: '',
    notes: '',
};

export function newPasangBatuLineKey(prefix: string): string {
    if (typeof crypto !== 'undefined' && 'randomUUID' in crypto) {
        return `${prefix}-${crypto.randomUUID()}`;
    }

    return `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 9)}`;
}

function PasangBatuFormStoneTable({
    title,
    columns,
    rows,
    emptyMessage,
}: {
    title: string;
    columns: string[];
    rows: ReactNode[][];
    emptyMessage: string;
}) {
    return (
        <section className="spkShowSection spkBatuPanelSection">
            <StoneSectionHeader title={title} />
            <div className="spkStoneTableWrap">
                <table className="spkStoneTable spkStoneAllocatedFlatTable">
                    <thead>
                        <tr>
                            {columns.map((column) => (
                                <th key={column} scope="col">
                                    {column}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.length === 0 ? (
                            <tr>
                                <td colSpan={columns.length}>
                                    <div className="spkStoneEmpty">
                                        <Text>{emptyMessage}</Text>
                                    </div>
                                </td>
                            </tr>
                        ) : (
                            rows.map((cells, index) => (
                                <tr key={`${title}-${index}`}>
                                    {cells.map((cell, cellIndex) => (
                                        <td
                                            key={`${title}-${index}-${cellIndex}`}
                                        >
                                            {cell}
                                        </td>
                                    ))}
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

function StoneSectionHeader({ title }: { title: string }) {
    return (
        <h3 className="spkShowSectionTitle spkPasangBatuBatuSubsectionTitle">
            {title}
        </h3>
    );
}

function resolveStoneLabel(
    stoneOptions: PasangBatuStoneOption[],
    stoneId: string,
): string {
    if (stoneId.trim() === '') {
        return '—';
    }

    return (
        stoneOptions.find((option) => option.value === stoneId)?.label ??
        `Batu #${stoneId}`
    );
}

function resolveDiamondMeta(
    diamondOptions: PasangBatuDiamondOption[],
    diamondId: string,
): PasangBatuDiamondOption | null {
    if (diamondId.trim() === '') {
        return null;
    }

    return diamondOptions.find((option) => option.value === diamondId) ?? null;
}

function microStoneDisplay(
    line: SettingStoneLine,
    stoneOptions: PasangBatuStoneOption[],
) {
    return displayStoneWithNotes(
        resolveStoneLabel(stoneOptions, line.stone_id),
        line.notes.trim() !== '' ? line.notes : null,
    );
}

function dossierAllocatedLabel(
    meta: PasangBatuDiamondOption | null,
    mounted: MountedStoneLine,
): string {
    if (meta !== null) {
        const parts = [
            meta.code?.trim(),
            meta.certificate?.trim(),
            meta.label?.trim(),
        ].filter((part) => part !== undefined && part !== '');

        if (parts.length > 0) {
            return parts[0] ?? '—';
        }
    }

    const code = mounted.diamond_code.trim();

    return code !== '' ? code : '—';
}

function dispositionButtons(
    disposition: PasangBatuMountedDisposition | 'terpasang' | 'return',
    onTerpasang: () => void,
    onReturn: () => void,
    onRemove: () => void,
) {
    return (
        <div className="spkPasangBatuBatchActions spkPasangBatuBatchActions--compact">
            <Button
                design={
                    disposition === 'terpasang' ? 'Emphasized' : 'Transparent'
                }
                type="Button"
                onClick={onTerpasang}
            >
                Terpasang
            </Button>
            <Button
                design={disposition === 'return' ? 'Attention' : 'Transparent'}
                type="Button"
                onClick={onReturn}
            >
                Return
            </Button>
            <Button design="Transparent" type="Button" onClick={onRemove}>
                Hapus
            </Button>
        </div>
    );
}

export function PasangBatuStoneEditor({
    stoneOptions,
    shapeOptions,
    diamondOptions,
    settingStones,
    returnStones,
    diamonds,
    mountedStones,
    errors,
    onSettingChange,
    onReturnChange,
    onDiamondsChange,
    onMountedChange,
}: PasangBatuStoneEditorProps) {
    const [settingDraft, setSettingDraft] = useState<SettingStoneDraft>(
        emptySettingStoneDraft,
    );
    const [diamondDraftId, setDiamondDraftId] = useState('');

    const mountedByBatch = new Map(
        mountedStones.map((line) => [line.batch_key, line]),
    );

    const dossierRows = diamonds
        .map((diamond) => {
            const mounted = mountedByBatch.get(diamond.batch_key);

            if (!mounted) {
                return null;
            }

            return { diamond, mounted };
        })
        .filter(
            (
                row,
            ): row is {
                diamond: DiamondLine;
                mounted: MountedStoneLine;
            } => row !== null,
        );

    const availableDiamondOptions = diamondOptions.filter(
        (option) => !diamonds.some((line) => line.diamond_id === option.value),
    );

    const setMicroDisposition = (
        line: SettingStoneLine,
        from: 'terpasang' | 'return',
        to: 'terpasang' | 'return',
    ) => {
        if (from === to) {
            return;
        }

        if (from === 'terpasang') {
            onSettingChange(
                settingStones.filter((item) => item.key !== line.key),
            );
            onReturnChange([...returnStones, line]);

            return;
        }

        onReturnChange(returnStones.filter((item) => item.key !== line.key));
        onSettingChange([...settingStones, line]);
    };

    const removeSettingLine = (line: SettingStoneLine) => {
        onSettingChange(settingStones.filter((item) => item.key !== line.key));
    };

    const removeReturnLine = (line: SettingStoneLine) => {
        onReturnChange(returnStones.filter((item) => item.key !== line.key));
    };

    const setDossierDisposition = (
        mounted: MountedStoneLine,
        disposition: 'terpasang' | 'return',
    ) => {
        if (mounted.disposition === disposition) {
            return;
        }

        onMountedChange(
            mountedStones.map((item) =>
                item.key === mounted.key ? { ...item, disposition } : item,
            ),
        );
    };

    const removeDossierRow = (mounted: MountedStoneLine) => {
        onDiamondsChange(
            diamonds.filter((item) => item.batch_key !== mounted.batch_key),
        );
        onMountedChange(
            mountedStones.filter(
                (item) => item.batch_key !== mounted.batch_key,
            ),
        );
    };

    const addSettingStone = () => {
        if (settingDraft.stoneId === '') {
            return;
        }

        onSettingChange([
            ...settingStones,
            {
                key: newPasangBatuLineKey('setting'),
                stone_id: settingDraft.stoneId,
                pcs: settingDraft.pcs.trim(),
                crt: settingDraft.crt.trim(),
                notes: settingDraft.notes.trim(),
            },
        ]);
        setSettingDraft(emptySettingStoneDraft);
    };

    const addDiamond = () => {
        const option = resolveDiamondMeta(diamondOptions, diamondDraftId);

        if (option === null) {
            return;
        }

        const batchKey = newPasangBatuLineKey('batch');

        onDiamondsChange([
            ...diamonds,
            {
                key: newPasangBatuLineKey('diamond'),
                batch_key: batchKey,
                diamond_id: option.value,
            },
        ]);
        onMountedChange([
            ...mountedStones,
            {
                key: newPasangBatuLineKey('mounted'),
                batch_key: batchKey,
                diamond_code: option.code ?? option.label,
                shape_id: '',
                pcs: '1',
                crt: option.crt ?? '',
                size: '',
                disposition: 'terpasang',
            },
        ]);
        setDiamondDraftId('');
    };

    const microSettingRows = settingStones.map((line) => [
        microStoneDisplay(line, stoneOptions),
        displayCell(line.pcs),
        displayCrt(line.crt),
        dispositionButtons(
            'terpasang',
            () => setMicroDisposition(line, 'terpasang', 'terpasang'),
            () => setMicroDisposition(line, 'terpasang', 'return'),
            () => removeSettingLine(line),
        ),
    ]);

    const microReturnRows = returnStones.map((line) => [
        microStoneDisplay(line, stoneOptions),
        displayCell(line.pcs),
        displayCrt(line.crt),
        dispositionButtons(
            'return',
            () => setMicroDisposition(line, 'return', 'terpasang'),
            () => setMicroDisposition(line, 'return', 'return'),
            () => removeReturnLine(line),
        ),
    ]);

    const dossierPendingRows = dossierRows.filter(
        ({ mounted }) => mounted.disposition === 'pending',
    );
    const dossierTerpasangRows = dossierRows.filter(
        ({ mounted }) => mounted.disposition === 'terpasang',
    );
    const dossierReturnRows = dossierRows.filter(
        ({ mounted }) => mounted.disposition === 'return',
    );

    const dossierMicroStyleRow = ({
        diamond,
        mounted,
    }: {
        diamond: DiamondLine;
        mounted: MountedStoneLine;
    }) => {
        const meta = resolveDiamondMeta(diamondOptions, diamond.diamond_id);
        const disposition =
            mounted.disposition === 'return'
                ? 'return'
                : mounted.disposition === 'terpasang'
                  ? 'terpasang'
                  : 'pending';

        return [
            displayCell(dossierAllocatedLabel(meta, mounted)),
            displayCell(mounted.pcs),
            displayCrt(
                mounted.crt.trim() !== ''
                    ? mounted.crt
                    : (meta?.crt ?? null),
            ),
            dispositionButtons(
                disposition,
                () => setDossierDisposition(mounted, 'terpasang'),
                () => setDossierDisposition(mounted, 'return'),
                () => removeDossierRow(mounted),
            ),
        ];
    };

    const settingRows = [
        ...microSettingRows,
        ...dossierPendingRows.map((row) => dossierMicroStyleRow(row)),
    ];

    const returnRows = [
        ...microReturnRows,
        ...dossierReturnRows.map((row) => dossierMicroStyleRow(row)),
    ];

    const dossierTerpasangTableRows = dossierTerpasangRows.map(
        ({ diamond, mounted }) => {
            const meta = resolveDiamondMeta(diamondOptions, diamond.diamond_id);

            return [
                displayCell(meta?.code ?? meta?.label),
                displayCell(meta?.certificate),
                displayCell(meta?.label),
                displayCell(meta?.shape),
                displayCrt(meta?.crt ?? mounted.crt),
                displayCell(mounted.pcs),
                displayCell(mounted.size),
                dispositionButtons(
                    'terpasang',
                    () => setDossierDisposition(mounted, 'terpasang'),
                    () => setDossierDisposition(mounted, 'return'),
                    () => removeDossierRow(mounted),
                ),
            ];
        },
    );

    return (
        <section className="spkShowSection spkBatuPanelSection spkPasangBatuBatchSection">
            <p className="spkPasangBatuBatchNote">
                Batu dossier yang sudah dialokasikan muncul di{' '}
                <strong>Setting batu</strong>. Tandai{' '}
                <strong>Terpasang</strong> agar pindah ke tabel Batu Terpasang
                dan masuk ringkasan dokumen.
            </p>

            <div className="spkPasangBatuAddSection">
                <div className="spkPasangBatuAddRow">
                    <Select
                        accessibleName="Batu setting"
                        onChange={(event) =>
                            setSettingDraft({
                                ...settingDraft,
                                stoneId:
                                    event.detail.selectedOption.value ?? '',
                            })
                        }
                    >
                        <Option value="" selected={settingDraft.stoneId === ''}>
                            Pilih batu
                        </Option>
                        {stoneOptions.map((option) => (
                            <Option
                                key={option.value}
                                value={option.value}
                                selected={settingDraft.stoneId === option.value}
                            >
                                {option.label}
                            </Option>
                        ))}
                    </Select>
                    <Input
                        type="Number"
                        accessibleName="Pcs batu setting"
                        placeholder="Pcs"
                        value={settingDraft.pcs}
                        onInput={(event) =>
                            setSettingDraft({
                                ...settingDraft,
                                pcs: event.target.value ?? '',
                            })
                        }
                    />
                    <Input
                        type="Number"
                        accessibleName="Crt batu setting"
                        placeholder="Crt"
                        value={settingDraft.crt}
                        onInput={(event) =>
                            setSettingDraft({
                                ...settingDraft,
                                crt: event.target.value ?? '',
                            })
                        }
                    />
                    <Input
                        accessibleName="Catatan batu setting"
                        placeholder="Catatan"
                        value={settingDraft.notes}
                        onInput={(event) =>
                            setSettingDraft({
                                ...settingDraft,
                                notes: event.target.value ?? '',
                            })
                        }
                    />
                    <Button
                        design="Emphasized"
                        type="Button"
                        disabled={settingDraft.stoneId === ''}
                        onClick={addSettingStone}
                    >
                        Tambah batu
                    </Button>
                </div>

                <div className="spkPasangBatuAddRow">
                    <Select
                        accessibleName="Batu terpasang"
                        onChange={(event) =>
                            setDiamondDraftId(
                                event.detail.selectedOption.value ?? '',
                            )
                        }
                    >
                        <Option value="" selected={diamondDraftId === ''}>
                            Pilih batu terpasang
                        </Option>
                        {availableDiamondOptions.map((option) => (
                            <Option
                                key={option.value}
                                value={option.value}
                                selected={diamondDraftId === option.value}
                            >
                                {option.label}
                            </Option>
                        ))}
                    </Select>
                    <Button
                        design="Emphasized"
                        type="Button"
                        disabled={diamondDraftId === ''}
                        onClick={addDiamond}
                    >
                        Tambah batu terpasang
                    </Button>
                </div>
            </div>

            <div className="spkPasangBatuDetailBatuStack">
                <PasangBatuFormStoneTable
                    title="Setting batu"
                    columns={['Batu', 'Pcs', 'Crt', 'Aksi']}
                    rows={settingRows}
                    emptyMessage="Belum ada batu setting atau dialokasikan."
                />
                <PasangBatuFormStoneTable
                    title="Batu Terpasang"
                    columns={[
                        'Kode',
                        'Sertifikat',
                        'Tipe',
                        'Bentuk',
                        'Crt',
                        'Pcs',
                        'Ukuran',
                        'Aksi',
                    ]}
                    rows={dossierTerpasangTableRows}
                    emptyMessage="Belum ada batu terpasang."
                />
                <PasangBatuFormStoneTable
                    title="Retur batu"
                    columns={['Batu', 'Pcs', 'Crt', 'Aksi']}
                    rows={returnRows}
                    emptyMessage="Belum ada batu retur."
                />
            </div>

            {errors.setting_stones ||
            errors.return_stones ||
            errors.diamonds ||
            errors.mounted_stones ? (
                <Text className="spkFioriError">
                    Periksa kembali data batu sebelum menyimpan.
                </Text>
            ) : null}
        </section>
    );
}
