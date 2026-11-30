import React from 'react';
import { Head } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { AcademicYear, Exam, SchoolClass } from '@/types/exam';
import ExamForm from './ExamForm';

interface EditProps {
    exam: Exam;
    academicYears: AcademicYear[];
    classes: SchoolClass[];
}

export default function Edit({ exam, academicYears, classes }: EditProps) {
    return (
        <AuthenticatedLayout>
            <Head title={`Edit ${exam.name}`} />
            <ExamForm mode="edit" exam={exam} academicYears={academicYears} classes={classes} />
        </AuthenticatedLayout>
    );
}
