import Button from '@/Components/Button';
import Card from '@/Components/Card';
import { router, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { BASE, Check, Field, input, keep, td, th } from './ui';

type Pair = { name: string; value: string };
type Settings = {
    enabled: boolean;
    gateway_url: string | null;
    method: string;
    body_type: string;
    params: Pair[];
    headers: Pair[];
    success_text: string | null;
    sender_id: string | null;
    school_label: string | null;
    daily_limit: number;
    send_from: string;
    send_until: string;
    on_absent: boolean;
    on_late: boolean;
    on_in: boolean;
    on_out: boolean;
    alert_phones: string | null;
    has_api_key: boolean;
    templates: Record<string, string>;
};
type Message = {
    id: number;
    type: string;
    phone: string;
    body: string;
    status: string;
    note: string | null;
    gateway_response: string | null;
    student: string | null;
    time: string;
};
export type Sms = {
    settings: Settings;
    default_label: string;
    sent_today: number;
    messages: Message[];
    no_phone: { id: number; name: string; admission_number: string; class: string | null }[];
};

const templateLabels: Record<string, string> = { absent: 'Absent', late: 'Late', in: 'Came in', out: 'Went out', fee: 'Fee due' };
const statusColors: Record<string, string> = { sent: 'text-emerald-700', failed: 'text-red-700', cancelled: 'text-gray-500' };

/** Bangla fits 70 characters in one SMS, plain English 160. */
function parts(text: string) {
    const plain = /^[\x20-\x7E\n]*$/.test(text);
    const [one, many] = plain ? [160, 153] : [70, 67];
    return text.length <= one ? 1 : Math.ceil(text.length / many);
}

function Pairs({ title, hint, rows, onChange, errors, prefix }: { title: string; hint: string; rows: Pair[]; onChange: (rows: Pair[]) => void; errors: Record<string, string>; prefix: string }) {
    const set = (index: number, change: Partial<Pair>) => onChange(rows.map((row, i) => (i === index ? { ...row, ...change } : row)));
    return (
        <fieldset>
            <legend className="text-sm font-medium text-gray-700">{title}</legend>
            <p className="mb-2 text-xs text-gray-500">{hint}</p>
            <div className="space-y-2">
                {rows.map((row, index) => (
                    <div key={index}>
                        <div className="flex gap-2">
                            <input className={input} aria-label={`${title} name ${index + 1}`} placeholder="Name" value={row.name} onChange={(e) => set(index, { name: e.target.value })} />
                            <input className={input} aria-label={`${title} value ${index + 1}`} placeholder="Value" value={row.value ?? ''} onChange={(e) => set(index, { value: e.target.value })} />
                            <Button type="button" size="sm" variant="ghost" aria-label={`Remove ${title} ${index + 1}`} onClick={() => onChange(rows.filter((_, i) => i !== index))}>
                                <Trash2 className="h-4 w-4 text-red-600" />
                            </Button>
                        </div>
                        {(errors[`${prefix}.${index}.name`] || errors[`${prefix}.${index}.value`]) && (
                            <p className="text-xs text-red-600">{errors[`${prefix}.${index}.name`] || errors[`${prefix}.${index}.value`]}</p>
                        )}
                    </div>
                ))}
                <Button type="button" size="sm" variant="outline" icon={<Plus className="h-4 w-4" />} onClick={() => onChange([...rows, { name: '', value: '' }])}>
                    Add
                </Button>
            </div>
        </fieldset>
    );
}

export default function SmsTab({ sms }: { sms: Sms }) {
    const { has_api_key, ...saved } = sms.settings;
    const form = useForm({
        ...saved,
        gateway_url: saved.gateway_url ?? '',
        success_text: saved.success_text ?? '',
        sender_id: saved.sender_id ?? '',
        school_label: saved.school_label ?? '',
        alert_phones: saved.alert_phones ?? '',
        params: saved.params.length
            ? saved.params
            : [
                  { name: 'api_key', value: '{api_key}' },
                  { name: 'senderid', value: '{sender}' },
                  { name: 'number', value: '{to}' },
                  { name: 'message', value: '{message}' },
              ],
        api_key: '',
        clear_api_key: false as boolean,
    });
    const test = useForm({ phone: '' });
    const errors = form.errors as Record<string, string>;
    const preview = (type: string) =>
        (form.data.templates[type] ?? '')
            .replace('{name}', 'মোঃ রাফি ইসলাম')
            .replace('{time}', '৯:১৫')
            .replace('{amount}', '১,৫০০')
            .replace('{date}', '০১/০২/২০২৭')
            .replace('{school}', form.data.school_label || sms.default_label);

    return (
        <div className="space-y-4">
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(`${BASE}/sms`, { preserveScroll: true, onSuccess: () => form.setData((data) => ({ ...data, api_key: '', clear_api_key: false })) });
                }}
                className="space-y-4"
            >
                <Card title="What to send" subtitle={`${sms.sent_today} SMS today, limit ${sms.settings.daily_limit}`}>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Check label="Turn on SMS" checked={form.data.enabled} onChange={(on) => form.setData('enabled', on)} />
                        <Check label="Absent" checked={form.data.on_absent} onChange={(on) => form.setData('on_absent', on)} />
                        <Check label="Late" checked={form.data.on_late} onChange={(on) => form.setData('on_late', on)} />
                        <Check label="Came in" checked={form.data.on_in} onChange={(on) => form.setData('on_in', on)} />
                        <Check label="Went out" checked={form.data.on_out} onChange={(on) => form.setData('on_out', on)} />
                    </div>
                    <p className="mt-3 text-xs text-gray-500">An absent SMS waits 10 minutes, so a wrong mark can be corrected first. Each student gets at most one SMS per event a day.</p>
                    <div className="mt-4 grid gap-3 sm:grid-cols-3">
                        <Field label="Send from" error={errors.send_from}>
                            <input type="time" className={input} value={form.data.send_from} onChange={(e) => form.setData('send_from', e.target.value)} required />
                        </Field>
                        <Field label="Send until" error={errors.send_until}>
                            <input type="time" className={input} value={form.data.send_until} onChange={(e) => form.setData('send_until', e.target.value)} required />
                        </Field>
                        <Field label="Daily limit" error={errors.daily_limit}>
                            <input type="number" min={1} className={input} value={form.data.daily_limit} onChange={(e) => form.setData('daily_limit', Number(e.target.value))} required />
                        </Field>
                        <Field label="Alert numbers" error={errors.alert_phones} hint="For machine problems. Separate with commas.">
                            <input className={input} value={form.data.alert_phones} onChange={(e) => form.setData('alert_phones', e.target.value)} />
                        </Field>
                        <Field label="School name in SMS" error={errors.school_label} hint={`Short names cost less. Empty: ${sms.default_label}`}>
                            <input className={input} value={form.data.school_label} onChange={(e) => form.setData('school_label', e.target.value)} />
                        </Field>
                    </div>
                </Card>

                <Card title="Messages" subtitle="You can use {name}, {time}, {date}, {amount} and {school}.">
                    <div className="grid gap-4 lg:grid-cols-2">
                        {Object.entries(templateLabels).map(([type, label]) => (
                            <Field key={type} label={label} error={errors[`templates.${type}`]} hint={`${preview(type)} (${preview(type).length} characters, ${parts(preview(type))} SMS)`}>
                                <textarea
                                    rows={2}
                                    className={input}
                                    value={form.data.templates[type] ?? ''}
                                    onChange={(e) => form.setData('templates', { ...form.data.templates, [type]: e.target.value })}
                                />
                            </Field>
                        ))}
                    </div>
                </Card>

                <Card title="SMS company" subtitle="Copy these from the company's API document.">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="API address (URL)" error={errors.gateway_url}>
                            <input className={input} value={form.data.gateway_url} placeholder="https://" onChange={(e) => form.setData('gateway_url', e.target.value)} />
                        </Field>
                        <Field label="API key" error={errors.api_key} hint={has_api_key ? 'A key is saved. Leave empty to keep it.' : 'Stored encrypted and never shown again.'}>
                            <input type="password" autoComplete="new-password" className={input} value={form.data.api_key} onChange={(e) => form.setData('api_key', e.target.value)} />
                        </Field>
                        <Field label="Method" error={errors.method}>
                            <select className={input} value={form.data.method} onChange={(e) => form.setData('method', e.target.value)}>
                                <option value="post">POST</option>
                                <option value="get">GET</option>
                            </select>
                        </Field>
                        {form.data.method === 'post' && (
                            <Field label="Data type" error={errors.body_type}>
                                <select className={input} value={form.data.body_type} onChange={(e) => form.setData('body_type', e.target.value)}>
                                    <option value="form">Form</option>
                                    <option value="json">JSON</option>
                                </select>
                            </Field>
                        )}
                        <Field label="Sender ID" error={errors.sender_id}>
                            <input className={input} value={form.data.sender_id} onChange={(e) => form.setData('sender_id', e.target.value)} />
                        </Field>
                        <Field label="Success text" error={errors.success_text} hint="Text the company's answer contains when it accepts an SMS. If empty, every HTTP 200 answer counts as sent.">
                            <input className={input} value={form.data.success_text} onChange={(e) => form.setData('success_text', e.target.value)} />
                        </Field>
                        {has_api_key && <Check label="Delete the saved API key" checked={form.data.clear_api_key} onChange={(on) => form.setData('clear_api_key', on)} />}
                    </div>
                    <div className="mt-4 grid gap-6 lg:grid-cols-2">
                        <Pairs
                            title="Parameters"
                            prefix="params"
                            hint="{to} is 8801..., {to_local} is 01..., also {message}, {sender}, {api_key}"
                            rows={form.data.params}
                            errors={errors}
                            onChange={(rows) => form.setData('params', rows)}
                        />
                        <Pairs title="Headers" prefix="headers" hint="Only if the company asks, for example Authorization: Bearer {api_key}" rows={form.data.headers} errors={errors} onChange={(rows) => form.setData('headers', rows)} />
                    </div>
                </Card>
                <div className="flex items-center justify-end gap-3">
                    {Object.keys(errors).length > 0 && <span className="text-sm text-red-600">Some fields need attention.</span>}
                    <Button type="submit" size="sm" loading={form.processing}>
                        Save SMS settings
                    </Button>
                </div>
            </form>

            <Card title="Test SMS" subtitle="Save first. This sends one real SMS, even while SMS is off.">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        test.post(`${BASE}/sms/test`, { preserveScroll: true });
                    }}
                    className="flex flex-wrap items-start gap-3"
                >
                    <div className="w-60">
                        <input className={input} aria-label="Mobile number" placeholder="01712345678" value={test.data.phone} onChange={(e) => test.setData('phone', e.target.value)} required />
                        {test.errors.phone && <p className="mt-1 text-xs text-red-600">{test.errors.phone}</p>}
                    </div>
                    <Button type="submit" size="sm" loading={test.processing}>
                        Send test
                    </Button>
                </form>
            </Card>

            {sms.no_phone.length > 0 && (
                <Card title={`${sms.no_phone.length} students without a mobile number`} subtitle="Their guardians cannot get SMS. Add a number on the student's page.">
                    <div className="max-h-64 overflow-auto">
                        <ul className="grid gap-1 text-sm sm:grid-cols-2">
                            {sms.no_phone.map((row) => (
                                <li key={row.id}>
                                    <a className="text-emerald-700 hover:underline" href={`/students/${row.id}/edit`}>
                                        {row.name}
                                    </a>{' '}
                                    <span className="text-gray-500">
                                        {row.admission_number}, {row.class}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                </Card>
            )}

            <Card title="Last 100 SMS">
                {sms.messages.length === 0 ? (
                    <p className="py-8 text-center text-sm text-gray-500">No SMS yet.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-gray-200">
                            <thead>
                                <tr>
                                    {['Time', 'To', 'Message', 'Status', ''].map((label) => (
                                        <th key={label} className={th}>
                                            {label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200">
                                {sms.messages.map((row) => (
                                    <tr key={row.id}>
                                        <td className={`${td} whitespace-nowrap`}>{row.time}</td>
                                        <td className={td}>
                                            <span className="font-mono">{row.phone}</span>
                                            <div className="text-xs text-gray-500">{row.student}</div>
                                        </td>
                                        <td className={td}>{row.body}</td>
                                        <td className={`${td} ${statusColors[row.status] ?? 'text-amber-700'}`} title={row.gateway_response ?? undefined}>
                                            <span className="capitalize">{row.status}</span>
                                            {row.note && <div className="text-xs">{row.note}</div>}
                                        </td>
                                        <td className={td}>
                                            {row.status === 'failed' && row.type !== 'test' && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => confirm('Send this SMS again? If the first one did arrive, the guardian gets it twice.') && router.post(`${BASE}/sms/${row.id}/retry`, {}, keep)}
                                                >
                                                    Retry
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>
        </div>
    );
}
