import { createClient, type OtpChallenge, type OtpPurpose } from '@lumora/api-client';

export { ApiError, MASTERY_LABEL, messageOf } from '@lumora/api-client';
export type {
  ReferralView,
  FamilyPlanView,
  VentureFeedbackReply,
  TalkView,
  TalkQuestionView,
  OpportunityListing,
  OpportunityApplicationView,
  OpportunitiesHome,
  ApplicationStatus,
  MentorCard,
  MentorsHome,
  SessionNotes,
  CompetitionView,
  CompetitionAward,
  LessonRoomJoin,
  ExamDate,
  RevisionSession,
  RevisionView,
  ExamSummary,
  ExamOptions,
  ExamResult,
  ExamQuestion,
  ExamView,
  TeacherRating,
  HelpRequestView,
  HelpNowHome,
  HelpOffer,
  TeacherDuty,
  TeacherReview, TeacherCard, TeacherDetail, LessonStatus, LessonView, LessonLists, AskTeacherHome, CvActivity, CvSection, CvEditable, CvDocument, CvLink, CvView, BursaryItem, BursarySearch, SubjectGuideOptions, SubjectCombo, SubjectComboResult, ApsMark, ApsUniversity, ApsCheck, ApsProgramme, ApsReport, SimulationCard, SimulationScene, SimulationView, SimulationTurn, SimulationRunView, SimulationChoiceReply, SimulationSayReply, SimulationFinishReply, StudyProgramme, Account, AppConfig, Approval, ChildDashboard, FamilyDashboard, RestStatus, SparkAnswer, SparkCardsView, ChallengeView, ChallengeTestReply, Celebration, PortfolioView, PortfolioProject, PortfolioBadge, SchoolLinkView, SchoolLookup, GamesView, GamePlayReply, MakeEvidence, WorkbenchSkill, WorkbenchPart, WorkbenchResult, CareerCard, CareerHelper, CareerPage, CareersOverview, StrengthArea, StrengthMapView, DiscoveryList, DiscoveryPlay, DiscoveryFinish, DiscoverySummary, DiscoveryItemView, CalendarView, InAppNotifications, NotificationChannel, NotificationPreferences, LumContext, LumMessage, LumReply, LumStatus, LumTool, LearnerHomeView, MasteryLevel, MasteryView, AssessmentOptions, AssessmentQuestion, AssessmentResult, AssessmentView, CoachAnswerReply, CoachQuestion, CoachSessionView, CoachSummary, LearnerPlan, PlanItem, TopicLesson, ContentReportReason, ExplanationBody, WorkedExampleBody, OnboardingState, OnboardingStep, PlacementQuestion, PlacementSessionView, PlacementAnswerReply, PlacementResult, SubjectChoice, AvatarItemState, AvatarState, Billing, BillingPayment, CheckoutRedirect, ConsentItem, Entitlements, Grade, Learner, OtpChallenge, OtpPurpose, Plan } from '@lumora/api-client';

/**
 * Calls the Lumora API from the web portals with the session cookie
 * (Sanctum SPA mode). Laravel's XSRF cookie is sent back as a header.
 */

function xsrfToken(): string | null {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : null;
}

/** The shared Lumora client (@lumora/api-client) with the session cookie and Laravel's XSRF header. */
const request = createClient({
    baseUrl: '',
    client: 'web',
    credentials: 'same-origin',
    headers: (): Record<string, string> => {
        const token = xsrfToken();
        return token ? { 'X-XSRF-TOKEN': token } : {};
    },
    onUnauthorized: (data) => {
        if (data.reason === 'idle_timeout') window.location.assign('/sign-in');
    },
});

export function api<T = Record<string, unknown>>(method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE', url: string, body?: unknown): Promise<T> {
    return request<T>(method, url, body);
}

export const otp = {
    request: (destination: string, purpose: OtpPurpose, channel?: 'sms' | 'whatsapp') =>
        api<OtpChallenge>('POST', '/api/v1/auth/otp/request', { destination, purpose, channel }),
    resend: (challengeId: string, channel?: 'sms' | 'whatsapp') => api<OtpChallenge>('POST', '/api/v1/auth/otp/resend', { challenge_id: challengeId, channel }),
    verify: (challengeId: string, code: string) =>
        api<{ verification_token: string }>('POST', '/api/v1/auth/otp/verify', { challenge_id: challengeId, code }),
};
