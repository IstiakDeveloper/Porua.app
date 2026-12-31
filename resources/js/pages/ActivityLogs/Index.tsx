import Card from '@/Components/Card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { bdDateTimeLabel } from '@/utils/datetime';
import { Head, Link } from '@inertiajs/react';

interface Log {
    id: number;
    action: string;
    description: string | null;
    created_at: string;
    user: { name: string } | null;
}

interface Props {
    logs: { data: Log[]; prev_page_url: string | null; next_page_url: string | null };
}

export default function Index({ logs }: Props) {
    return (
        <AuthenticatedLayout>
            <Head title="Activity Log" />
            <div className="space-y-6">
                <h1 className="text-2xl font-bold text-gray-900">Activity Log</h1>
                <Card>
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-gray-200 text-sm">
                            <thead>
                                <tr className="text-left text-xs uppercase text-gray-500">
                                    {['Time', 'User', 'Action', 'Details'].map((label) => (
                                        <th key={label} className="px-3 py-2">
                                            {label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200">
                                {logs.data.map((log) => (
                                    <tr key={log.id}>
                                        <td className="whitespace-nowrap px-3 py-2">{bdDateTimeLabel(log.created_at)}</td>
                                        <td className="px-3 py-2">{log.user?.name ?? '-'}</td>
                                        <td className="px-3 py-2 capitalize">{log.action}</td>
                                        <td className="px-3 py-2">{log.description ?? 'Not recorded'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <div className="mt-4 flex justify-between text-sm text-emerald-700">
                        {logs.prev_page_url ? <Link href={logs.prev_page_url}>Newer</Link> : <span />}
                        {logs.next_page_url && <Link href={logs.next_page_url}>Older</Link>}
                    </div>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
