import React from 'react';
import { Head } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { AcademicYear, SchoolClass } from '@/types/exam';
import ExamForm from './ExamForm';

interface CreateProps {
    academicYears: AcademicYear[];
    classes: SchoolClass[];
}

export default function Create({ academicYears, classes }: CreateProps) {
    return (
        <AuthenticatedLayout>
            <Head title="Create Exam" />
            <ExamForm mode="create" academicYears={academicYears} classes={classes} />
        </AuthenticatedLayout>
    );
}
