import { defineStore } from 'pinia'
import api from '@/services/api'

/**
 * Thin wrappers over the exam API. They return the server's JSON untouched and
 * let errors propagate: each view decides how to present them (useNotify).
 */
export const useExamsStore = defineStore('exams', () => {
  const unwrap = (res) => res.data

  // ── Exams ────────────────────────────────────────────────────────────────
  const listExams = (params = {}) => api.get('/exams', { params }).then(unwrap)
  const getReadiness = () => api.get('/exams/readiness').then(unwrap)
  const getExam = (id) => api.get(`/exams/${id}`).then(unwrap)
  const createExam = (payload) => api.post('/exams', payload).then(unwrap)
  const updateExam = (id, payload) => api.put(`/exams/${id}`, payload).then(unwrap)
  const deleteExam = (id) => api.delete(`/exams/${id}`).then(unwrap)
  const openExam = (id) => api.post(`/exams/${id}/open`).then(unwrap)
  const publishExam = (id) => api.post(`/exams/${id}/publish`).then(unwrap)
  const unpublishExam = (id) => api.post(`/exams/${id}/unpublish`).then(unwrap)

  // ── Classes ──────────────────────────────────────────────────────────────
  const createClass = (payload) => api.post('/school-classes', payload).then(unwrap)
  const updateClass = (id, payload) => api.put(`/school-classes/${id}`, payload).then(unwrap)
  const deleteClass = (id) => api.delete(`/school-classes/${id}`).then(unwrap)

  // ── Teachers ─────────────────────────────────────────────────────────────
  const getMyAssignments = () => api.get('/exams/my-assignments').then(unwrap)
  const listTeachers = () => api.get('/teacher-assignments').then(unwrap)
  const saveTeacherAssignments = (userId, assignments) =>
    api.put(`/teacher-assignments/${userId}`, { assignments }).then(unwrap)

  // ── Setup ────────────────────────────────────────────────────────────────
  const listSubjects = (params = {}) => api.get('/subjects', { params }).then(unwrap)
  const createSubject = (payload) => api.post('/subjects', payload).then(unwrap)
  const updateSubject = (id, payload) => api.put(`/subjects/${id}`, payload).then(unwrap)
  const deleteSubject = (id) => api.delete(`/subjects/${id}`).then(unwrap)

  const listClassSubjects = () => api.get('/class-subjects').then(unwrap)
  const syncClassSubjects = (classId, subjectIds) =>
    api.put(`/class-subjects/${classId}`, { subject_ids: subjectIds }).then(unwrap)

  const getGradingScale = () => api.get('/grading-scale').then(unwrap)
  const saveGradingScale = (bands) => api.put('/grading-scale', { bands }).then(unwrap)

  // ── Marks and results ────────────────────────────────────────────────────
  const getMarksGrid = (examId, classId, subjectId) =>
    api.get(`/exams/${examId}/marks`, { params: { school_class_id: classId, subject_id: subjectId } }).then(unwrap)
  const saveMarks = (examId, classId, subjectId, entries) =>
    api.put(`/exams/${examId}/marks`, { school_class_id: classId, subject_id: subjectId, entries }).then(unwrap)

  const getClassResults = (examId, classId) =>
    api.get(`/exams/${examId}/class-results`, { params: { school_class_id: classId } }).then(unwrap)
  const getReportCard = (examId, studentId) =>
    api.get(`/exams/${examId}/students/${studentId}/report-card`).then(unwrap)

  // ── Parent portal ────────────────────────────────────────────────────────
  const parentExams = (studentId) => api.get('/parent/exam-results', { params: { student_id: studentId } }).then(unwrap)
  const parentReportCard = (examId, studentId) =>
    api.get(`/parent/exam-results/${examId}`, { params: { student_id: studentId } }).then(unwrap)

  /** Fetch a PDF and hand it to the browser as a download. */
  async function downloadPdf(url, params, fallbackName) {
    const res = await api.get(url, { params, responseType: 'blob' })
    const disposition = res.headers?.['content-disposition'] || ''
    const name = /filename="?([^";]+)"?/i.exec(disposition)?.[1] || fallbackName

    const href = window.URL.createObjectURL(new Blob([res.data], { type: 'application/pdf' }))
    const link = document.createElement('a')
    link.href = href
    link.download = name
    document.body.appendChild(link)
    link.click()
    link.remove()
    window.URL.revokeObjectURL(href)
  }

  return {
    listExams, getReadiness, getExam, createExam, updateExam, deleteExam, openExam, publishExam, unpublishExam,
    createClass, updateClass, deleteClass,
    getMyAssignments, listTeachers, saveTeacherAssignments,
    listSubjects, createSubject, updateSubject, deleteSubject,
    listClassSubjects, syncClassSubjects, getGradingScale, saveGradingScale,
    getMarksGrid, saveMarks, getClassResults, getReportCard,
    parentExams, parentReportCard, downloadPdf,
  }
})
