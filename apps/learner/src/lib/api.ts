/**
 * Lumora API for the mobile app: the shared client (@lumora/api-client)
 * with a bearer token and "X-Lumora-Client: app".
 */
import { createClient } from '@lumora/api-client';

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
  TeacherReview, TeacherCard, TeacherDetail, LessonStatus, LessonView, LessonLists, AskTeacherHome, CvActivity, CvSection, CvEditable, CvDocument, CvLink, CvView, BursaryItem, BursarySearch, SubjectGuideOptions, SubjectCombo, SubjectComboResult, ApsMark, ApsUniversity, ApsCheck, ApsProgramme, ApsReport, SimulationCard, SimulationScene, SimulationView, SimulationTurn, SimulationRunView, SimulationChoiceReply, SimulationSayReply, SimulationFinishReply, StudyProgramme, Account, AppConfig, Approval, ChildDashboard, FamilyDashboard, RestStatus, SparkAnswer, SparkCardsView, ChallengeView, ChallengeTestReply, Celebration, PortfolioView, PortfolioProject, SchoolLinkView, SchoolLookup, GamesView, GamePlayReply, WorkbenchSkill, WorkbenchResult, LabDesignView, MakeEvidence, CareerCard, CareerHelper, CareerPage, CareersOverview, StrengthArea, StrengthMapView, DiscoveryList, DiscoveryPlay, DiscoveryFinish, DiscoverySummary, DiscoveryItemView, CalendarView, InAppNotifications, NotificationChannel, NotificationPreferences, LumContext, LumMessage, LumReply, LumStatus, LumTool, LearnerHomeView, MasteryLevel, MasteryView, AssessmentOptions, AssessmentQuestion, AssessmentResult, AssessmentView, CoachAnswerReply, CoachQuestion, CoachSessionView, CoachSummary, OfflineCoachPack, LearnerPlan, PlanItem, PlacementResult, TopicLesson, ContentReportReason, OnboardingState, OnboardingStep, PlacementAnswerReply, PlacementQuestion, PlacementSessionView, SubjectChoice, AvatarItemState, AvatarState, Billing, ConsentItem, Entitlements, Grade, Learner, OtpChallenge, Plan, WorldKey } from '@lumora/api-client';

export const API_URL = (process.env.EXPO_PUBLIC_API_URL ?? 'http://localhost:8000').replace(/\/$/, '');

export const request = createClient({ baseUrl: `${API_URL}/api/v1`, client: 'app' });
