import { useEffect, useRef, useState } from 'react';
import { spkList } from '@/actions/App/Http/Controllers/DashboardController';
import type { DashboardStatusSpkItem } from '@/components/dashboard/sort-status-rows';
import type { DashboardListKey } from '@/types/dashboard-list';

export function useDashboardSpkList(
    openList: DashboardListKey | null,
    month: string,
): {
    openListRows: DashboardStatusSpkItem[];
    listLoading: boolean;
    listError: string | null;
} {
    const cacheRef = useRef<
        Partial<Record<DashboardListKey, DashboardStatusSpkItem[]>>
    >({});
    const [openListRows, setOpenListRows] = useState<DashboardStatusSpkItem[]>(
        [],
    );
    const [listLoading, setListLoading] = useState(false);
    const [listError, setListError] = useState<string | null>(null);

    useEffect(() => {
        if (openList === null) {
            setOpenListRows([]);
            setListLoading(false);
            setListError(null);

            return;
        }

        const cached = cacheRef.current[openList];

        if (cached) {
            setOpenListRows(cached);
            setListLoading(false);
            setListError(null);

            return;
        }

        let cancelled = false;
        setListLoading(true);
        setListError(null);
        setOpenListRows([]);

        const url = spkList.url({
            query: {
                key: openList,
                month,
            },
        });

        fetch(url, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        })
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error('Gagal memuat daftar SPK.');
                }

                return response.json() as Promise<{
                    rows: DashboardStatusSpkItem[];
                }>;
            })
            .then((payload) => {
                if (cancelled) {
                    return;
                }

                cacheRef.current[openList] = payload.rows;
                setOpenListRows(payload.rows);
            })
            .catch(() => {
                if (cancelled) {
                    return;
                }

                setListError('Gagal memuat daftar SPK.');
                setOpenListRows([]);
            })
            .finally(() => {
                if (!cancelled) {
                    setListLoading(false);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [openList, month]);

    return { openListRows, listLoading, listError };
}