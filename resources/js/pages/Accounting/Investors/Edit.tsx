import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import ComboSelect from '@/Components/ComboSelect';
import { ArrowLeft, Save } from 'lucide-react';

function route(name: string, params?: any): string {
    const routes: Record<string, string> = {
        'accounting.investors.index': '/accounting/investors',
        'accounting.investors.update': '/accounting/investors',
    };
    const baseRoute = routes[name];
    return params ? `${baseRoute}/${params}` : baseRoute;
}

interface Investor {
    id: number;
    investor_code: string;
    name: string;
    contact_person: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
    investor_type: string;
    status: string;
    notes: string | null;
}

interface Props {
    investor: Investor;
}

export default function Edit({ investor }: Props) {
    const { data, setData, put, processing, errors } = useForm({
        investor_code: investor.investor_code,
        name: investor.name,
        contact_person: investor.contact_person || '',
        email: investor.email || '',
        phone: investor.phone || '',
        address: investor.address || '',
        investor_type: investor.investor_type,
        status: investor.status,
        notes: investor.notes || '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(route('accounting.investors.update', investor.id));
    };

    return (
        <AuthenticatedLayout>
            <Head title="Edit Investor" />

            <div className="py-12">
                <div className="max-w-4xl mx-auto sm:px-6 lg:px-8">
                    <div className="flex justify-between items-center mb-6">
                        <h2 className="text-3xl font-bold text-gray-800">Edit Investor</h2>
                        <Link
                            href={route('accounting.investors.index')}
                            className="inline-flex items-center px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-lg transition"
                        >
                            <ArrowLeft className="w-5 h-5 mr-2" />
                            Back
                        </Link>
                    </div>

                    <div className="bg-white shadow-sm rounded-lg p-6">
                        <form onSubmit={handleSubmit}>
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                {/* Investor Code */}
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-2">
                                        Investor Code <span className="text-red-500">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        value={data.investor_code}
                                        onChange={(e) => setData('investor_code', e.target.value)}
                                        className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 bg-gray-50"
                                        readOnly
                                    />
                                    {errors.investor_code && <p className="mt-1 text-sm text-red-600">{errors.investor_code}</p>}
                                </div>

                                {/* Name */}
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-2">
                                        Investor Name <span className="text-red-500">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        value={data.name}
                                        onChange={(e) => setData('name', e.target.value)}
                                        className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                                        placeholder="Enter investor name"
                                    />
                                    {errors.name && <p className="mt-1 text-sm text-red-600">{errors.name}</p>}
                                </div>

                                {/* Contact Person */}
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-2">Contact Person</label>
                                    <input
                                        type="text"
                                        value={data.contact_person}
                                        onChange={(e) => setData('contact_person', e.target.value)}
                                        className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                                        placeholder="Enter contact person name"
                                    />
                                    {errors.contact_person && <p className="mt-1 text-sm text-red-600">{errors.contact_person}</p>}
                                </div>

                                {/* Email */}
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-2">Email</label>
                                    <input
                                        type="email"
                                        value={data.email}
                                        onChange={(e) => setData('email', e.target.value)}
                                        className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                                        placeholder="investor@example.com"
                                    />
                                    {errors.email && <p className="mt-1 text-sm text-red-600">{errors.email}</p>}
                                </div>

                                {/* Phone */}
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-2">Phone</label>
                                    <input
                                        type="text"
                                        value={data.phone}
                                        onChange={(e) => setData('phone', e.target.value)}
                                        className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                                        placeholder="+880 XXX XXXX"
                                    />
                                    {errors.phone && <p className="mt-1 text-sm text-red-600">{errors.phone}</p>}
                                </div>

                                {/* Investor Type */}
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-2">
                                        Investor Type <span className="text-red-500">*</span>
                                    </label>
                                    <ComboSelect
                                        value={data.investor_type !== undefined && data.investor_type !== null ? String(data.investor_type) : ''}
                                        onChange={(val) => setData('investor_type', val ?? '')}
                                        required
                                        clearable={false}
                                        items={[
                                            { value: 'individual', label: 'Individual' },
                                            { value: 'organization', label: 'Organization' },
                                            { value: 'institution', label: 'Institution' },
                                            { value: 'government', label: 'Government' },
                                        ]}
                                    />
                                    {errors.investor_type && <p className="mt-1 text-sm text-red-600">{errors.investor_type}</p>}
                                </div>

                                {/* Status */}
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-2">
                                        Status <span className="text-red-500">*</span>
                                    </label>
                                    <ComboSelect
                                        value={data.status !== undefined && data.status !== null ? String(data.status) : ''}
                                        onChange={(val) => setData('status', val ?? '')}
                                        required
                                        clearable={false}
                                        items={[
                                            { value: 'active', label: 'Active' },
                                            { value: 'inactive', label: 'Inactive' },
                                        ]}
                                    />
                                    {errors.status && <p className="mt-1 text-sm text-red-600">{errors.status}</p>}
                                </div>

                                {/* Address */}
                                <div className="md:col-span-2">
                                    <label className="block text-sm font-medium text-gray-700 mb-2">Address</label>
                                    <textarea
                                        value={data.address}
                                        onChange={(e) => setData('address', e.target.value)}
                                        rows={3}
                                        className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                                        placeholder="Enter complete address"
                                    />
                                    {errors.address && <p className="mt-1 text-sm text-red-600">{errors.address}</p>}
                                </div>

                                {/* Notes */}
                                <div className="md:col-span-2">
                                    <label className="block text-sm font-medium text-gray-700 mb-2">Notes</label>
                                    <textarea
                                        value={data.notes}
                                        onChange={(e) => setData('notes', e.target.value)}
                                        rows={3}
                                        className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                                        placeholder="Any additional notes..."
                                    />
                                    {errors.notes && <p className="mt-1 text-sm text-red-600">{errors.notes}</p>}
                                </div>
                            </div>

                            <div className="mt-6 flex justify-end gap-4">
                                <Link
                                    href={route('accounting.investors.index')}
                                    className="px-6 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-lg transition"
                                >
                                    Cancel
                                </Link>
                                <button
                                    type="submit"
                                    disabled={processing}
                                    className="inline-flex items-center px-6 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg transition disabled:opacity-50"
                                >
                                    <Save className="w-5 h-5 mr-2" />
                                    {processing ? 'Updating...' : 'Update Investor'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
