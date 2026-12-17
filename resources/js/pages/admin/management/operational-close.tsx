import { Head, usePage } from '@inertiajs/react';
import { AdminPageShell } from '@/components/shared/admin-page-shell';
import { ManagementSectionNavigation } from '@/features/management/components/management-section-navigation';
import { OperationalClosePanels } from '@/features/management/components/operational-close-panels';
import type { OperationalClosePageProps } from '@/features/management/types';

export default function OperationalClose(props: OperationalClosePageProps) {
    const { auth } = usePage().props;
    const canManage = auth.permissions.includes('finance.manage');

    return (
        <>
            <Head title="Cierre operario" />
            <AdminPageShell
                title="Cierre operario"
                description="Definí el inicio de los reportes sin cambiar el historial ni los saldos."
                navigation={<ManagementSectionNavigation />}
            >
                <OperationalClosePanels {...props} canManage={canManage} />
            </AdminPageShell>
        </>
    );
}
