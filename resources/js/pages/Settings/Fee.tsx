import Button from '@/Components/Button';
import Card from '@/Components/Card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';

export default function Fee({ settings }: { settings: { monthly_fee_due_day?: string } }) {
    const { data, setData, post, processing } = useForm({
        settings: [{ key: 'monthly_fee_due_day', value: settings.monthly_fee_due_day || '10' }],
    });

    return (
        <AuthenticatedLayout>
            <Head title="Fee Settings" />
            <div className="space-y-6">
                <h1 className="text-2xl font-bold text-gray-900">Fee Settings</h1>
                <Card>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            post('/settings', { preserveScroll: true });
                        }}
                        className="max-w-md space-y-4"
                    >
                        <label className="block">
                            <span className="mb-1 block text-sm font-medium text-gray-700">Last day to pay the monthly fee</span>
                            <input
                                type="number"
                                min={1}
                                max={28}
                                required
                                className="w-full rounded-lg border border-gray-300 px-3 py-2"
                                value={data.settings[0].value}
                                onChange={(e) => setData('settings', [{ key: 'monthly_fee_due_day', value: e.target.value }])}
                            />
                            <span className="mt-1 block text-sm text-gray-500">
                                From the next day an unpaid bill is overdue. A change applies to bills made afterwards.
                            </span>
                        </label>
                        <Button type="submit" loading={processing}>
                            Save
                        </Button>
                    </form>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
