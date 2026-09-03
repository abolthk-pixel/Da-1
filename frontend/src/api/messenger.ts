import { apiClient } from './client';
import type { ApiResponse } from '@/types';

/* ------------------------------ types ------------------------------ */

export interface MessengerParticipant {
  id: number;
  firstName: string;
  lastName: string;
  username?: string;
  role: string;
  avatarUrl?: string | null;
  phone?: string | null;
}

export interface MessengerAttachment {
  name: string;
  url: string;
  sizeBytes: number;
  mimeType: string;
  type: 'image' | 'video' | 'document';
}

export interface MessengerPoll {
  id: number;
  conversationId: number;
  createdBy: number;
  question: string;
  isAnonymous: boolean;
  multipleChoice: boolean;
  isClosed: boolean;
  closesAt?: string | null;
  createdAt: string;
  options: { id: number; text: string; votes: number; voters: number[] }[];
  totalVotes: number;
}

export interface MessengerMessage {
  id: number;
  conversationId: number;
  senderId: number;
  replyToId?: number | null;
  forwardedFromId?: number | null;
  pollId?: number | null;
  clientKey?: string | null;
  kind: string;
  content: string;
  attachments: MessengerAttachment[];
  isEdited: boolean;
  silent: boolean;
  scheduledFor?: string | null;
  deletedForUserId?: number | null;
  deletedAt?: string | null;
  createdAt: string;
  updatedAt: string;
  sender?: MessengerParticipant;
  replyTo?: { id: number; sender?: { id: number; firstName: string; lastName: string } | null; preview?: string | null } | null;
  forwardedFrom?: { id: number; senderName: string; preview?: string } | null;
  poll?: MessengerPoll | null;
  reactionCounts?: Record<string, number[]>;
  // read receipts — how many recipients (other members) have read the message
  readCount?: number;
  recipientCount?: number;
  // client-side only
  tempId?: number;
  status?: 'sending' | 'sent' | 'failed';
}

export interface MessengerConversation {
  id: number;
  type: 'direct' | 'group' | 'channel' | 'saved';
  name?: string | null;
  avatarUrl?: string | null;
  description?: string | null;
  isPublic: boolean;
  sourceType?: string | null;
  sourceId?: number | null;
  settings?: Record<string, unknown>;
  createdBy: number;
  createdAt: string;
  updatedAt: string;
  participants: MessengerParticipant[];
  memberCount: number;
  memberRoles?: Record<number, string>;
  other?: MessengerParticipant | null;
  myRole?: string | null;
  myState?: {
    isMuted: boolean;
    mutedUntil?: string | null;
    isArchived: boolean;
    isPinned: boolean;
    pinOrder: number;
    notifySettings: Record<string, unknown>;
    lastReadAt?: string | null;
  } | null;
  lastMessage?: {
    id: number;
    senderId: number;
    content: string;
    kind: string;
    attachments: MessengerAttachment[];
    createdAt: string;
    silent: boolean;
    preview?: string;
  } | null;
  unreadCount: number;
  pinnedMessages?: { id: number; messageId: number; preview?: string | null }[];
}

export interface SearchResult {
  conversations: MessengerConversation[];
  messages: (MessengerMessage & { Conversation?: { id: number; type: string; name?: string | null } })[];
  users: MessengerParticipant[];
}

export interface SchoolGroupTemplate {
  sourceType: string;
  sourceId: number | null;
  name: string;
  kind: string;
  conversationId: number | null;
}

export interface ScheduledItem {
  id: number;
  conversationId: number;
  senderId: number;
  content: string;
  attachments: MessengerAttachment[];
  replyToId?: number | null;
  kind: string;
  silent: boolean;
  sendWhenOnline: boolean;
  scheduledFor: string;
  sentAt?: string | null;
  cancelledAt?: string | null;
}

export interface PrivacySettings {
  id: number;
  userId: number;
  messageFrom: 'everyone' | 'contacts' | 'nobody';
  addToGroups: 'everyone' | 'contacts' | 'nobody';
  seeOnline: boolean;
  seeLastSeen: boolean;
  seeProfile: boolean;
}

export interface UserProfile {
  id: number;
  firstName: string;
  lastName: string;
  username?: string | null;
  role: string;
  avatarUrl?: string | null;
  phone?: string | null;
  isSelf: boolean;
  blockedByMe: boolean;
  blockedMe: boolean;
  shared: { media: number; files: number; hasConversation: boolean; conversationId: number | null };
  presence: { online: boolean; lastSeen?: string | null };
  privacy?: PrivacySettings;
}

export interface PresenceEntry {
  online: boolean;
  lastSeen?: string | null;
}

/* ------------------------------ client ------------------------------ */

export const messengerApi = {
  /* conversations */
  conversations: () => apiClient.get<ApiResponse<MessengerConversation[]>>('/messenger/conversations').then((r) => r.data),
  conversation: (id: number) => apiClient.get<ApiResponse<MessengerConversation>>(`/messenger/conversations/${id}`).then((r) => r.data),
  createDirect: (userId: number) => apiClient.post<ApiResponse<MessengerConversation>>('/messenger/conversations', { type: 'direct', userId }).then((r) => r.data),
  createGroup: (name: string, participantIds: number[]) =>
    apiClient.post<ApiResponse<MessengerConversation>>('/messenger/conversations', { type: 'group', name, participantIds }).then((r) => r.data),
  createChannel: (name: string, description?: string, participantIds: number[] = []) =>
    apiClient.post<ApiResponse<MessengerConversation>>('/messenger/conversations', { type: 'channel', name, description, participantIds }).then((r) => r.data),
  updateConversation: (id: number, payload: { name?: string; description?: string; isPublic?: boolean; whoCanPost?: string; avatar?: File }) => {
    const form = new FormData();
    if (payload.name !== undefined) form.append('name', payload.name);
    if (payload.description !== undefined) form.append('description', payload.description);
    if (payload.isPublic !== undefined) form.append('isPublic', String(payload.isPublic));
    if (payload.whoCanPost !== undefined) form.append('whoCanPost', payload.whoCanPost);
    if (payload.avatar) form.append('avatar', payload.avatar);
    return apiClient.patch<ApiResponse<MessengerConversation>>(`/messenger/conversations/${id}`, form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    }).then((r) => r.data);
  },
  leave: (conversationId: number) => apiClient.post(`/messenger/conversations/${conversationId}/leave`).then((r) => r.data),
  removeConversation: (conversationId: number) => apiClient.delete(`/messenger/conversations/${conversationId}`).then((r) => r.data),
  markRead: (conversationId: number) => apiClient.post(`/messenger/conversations/${conversationId}/read`).then((r) => r.data),
  markUnread: (conversationId: number) => apiClient.post(`/messenger/conversations/${conversationId}/unread`).then((r) => r.data),

  /* per-user conversation state */
  pin: (id: number) => apiClient.post(`/messenger/conversations/${id}/pin`).then((r) => r.data),
  unpin: (id: number) => apiClient.post(`/messenger/conversations/${id}/unpin`).then((r) => r.data),
  mute: (id: number) => apiClient.post(`/messenger/conversations/${id}/mute`).then((r) => r.data),
  unmute: (id: number) => apiClient.post(`/messenger/conversations/${id}/unmute`).then((r) => r.data),
  archive: (id: number) => apiClient.post(`/messenger/conversations/${id}/archive`).then((r) => r.data),
  unarchive: (id: number) => apiClient.post(`/messenger/conversations/${id}/unarchive`).then((r) => r.data),

  /* members */
  addMembers: (conversationId: number, userIds: number[]) =>
    apiClient.post<ApiResponse<MessengerConversation>>(`/messenger/conversations/${conversationId}/members`, { userIds }).then((r) => r.data),
  removeMember: (conversationId: number, userId: number) =>
    apiClient.delete(`/messenger/conversations/${conversationId}/members/${userId}`).then((r) => r.data),
  setMemberRole: (conversationId: number, userId: number, role: 'owner' | 'admin' | 'member') =>
    apiClient.patch(`/messenger/conversations/${conversationId}/members/${userId}`, { role }).then((r) => r.data),

  /* messages */
  messages: (conversationId: number, params: { before?: number; after?: number; limit?: number } = {}) =>
    apiClient.get<ApiResponse<MessengerMessage[]>>(`/messenger/conversations/${conversationId}/messages`, { params }).then((r) => r.data),
  send: (conversationId: number, payload: { content?: string; replyToId?: number | null; files?: File[]; clientKey?: string; silent?: boolean; kind?: 'sticker' }) => {
    if (payload.files?.length) {
      const form = new FormData();
      if (payload.content) form.append('content', payload.content);
      if (payload.replyToId) form.append('replyToId', String(payload.replyToId));
      if (payload.clientKey) form.append('clientKey', payload.clientKey);
      if (payload.silent) form.append('silent', 'true');
      if (payload.kind) form.append('kind', payload.kind);
      payload.files.forEach((f) => form.append('files', f));
      return apiClient.post<ApiResponse<MessengerMessage>>(`/messenger/conversations/${conversationId}/messages`, form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      }).then((r) => r.data);
    }
    return apiClient.post<ApiResponse<MessengerMessage>>(`/messenger/conversations/${conversationId}/messages`, payload).then((r) => r.data);
  },
  edit: (messageId: number, content: string) => apiClient.put<ApiResponse<MessengerMessage>>(`/messenger/messages/${messageId}`, { content }).then((r) => r.data),
  remove: (messageId: number, scope: 'me' | 'everyone' = 'everyone') =>
    apiClient.delete(`/messenger/messages/${messageId}`, { params: { scope } }).then((r) => r.data),
  react: (messageId: number, emoji: string) => apiClient.post(`/messenger/messages/${messageId}/react`, { emoji }).then((r) => r.data),
  unreact: (messageId: number) => apiClient.delete(`/messenger/messages/${messageId}/react`).then((r) => r.data),
  readers: (messageId: number) => apiClient.get(`/messenger/messages/${messageId}/readers`).then((r) => r.data),
  /* reads */
  pinMessage: (messageId: number) => apiClient.post(`/messenger/messages/${messageId}/pin`).then((r) => r.data),
  unpinMessage: (messageId: number) => apiClient.delete(`/messenger/messages/${messageId}/pin`).then((r) => r.data),
  pinnedMessages: (conversationId: number) => apiClient.get<ApiResponse<MessengerMessage[]>>(`/messenger/conversations/${conversationId}/pinned`).then((r) => r.data),
  forward: (messageIds: number[], conversationIds: number[]) =>
    apiClient.post<ApiResponse<{ delivered: number[] }>>('/messenger/messages/forward', { messageIds, conversationIds }).then((r) => r.data),
  searchMessages: (conversationId: number, params: { q?: string; type?: string; senderId?: number; limit?: number }) =>
    apiClient.get<ApiResponse<MessengerMessage[]>>(`/messenger/conversations/${conversationId}/messages/search`, { params }).then((r) => r.data),
  shared: (conversationId: number) =>
    apiClient.get<ApiResponse<{ media: { id: number; createdAt: string; attachments: MessengerAttachment[] }[]; files: { id: number; createdAt: string; attachments: MessengerAttachment[]; content: string }[]; links: { id: number; createdAt: string; content: string }[] }>>(`/messenger/conversations/${conversationId}/shared`).then((r) => r.data),
  typing: (conversationId: number, isTyping: boolean) => apiClient.post(`/messenger/conversations/${conversationId}/typing`, { isTyping }).then((r) => r.data),

  /* saved / drafts / scheduled */
  saved: () => apiClient.get<ApiResponse<MessengerConversation>>('/messenger/saved').then((r) => r.data),
  drafts: () => apiClient.get<ApiResponse<{ id: number; conversationId: number; userId: number; content: string }[]>>('/messenger/drafts').then((r) => r.data),
  saveDraft: (conversationId: number, content: string) => apiClient.put(`/messenger/drafts/${conversationId}`, { content }).then((r) => r.data),
  deleteDraft: (conversationId: number) => apiClient.delete(`/messenger/drafts/${conversationId}`).then((r) => r.data),
  scheduled: () => apiClient.get<ApiResponse<ScheduledItem[]>>('/messenger/scheduled').then((r) => r.data),
  createScheduled: (conversationId: number, payload: { content: string; scheduledFor: string; replyToId?: number | null; silent?: boolean; sendWhenOnline?: boolean }) =>
    apiClient.post<ApiResponse<ScheduledItem>>(`/messenger/conversations/${conversationId}/scheduled`, payload).then((r) => r.data),
  rescheduleScheduled: (id: number, payload: { content?: string; scheduledFor?: string }) =>
    apiClient.patch(`/messenger/scheduled/${id}`, payload).then((r) => r.data),
  cancelScheduled: (id: number) => apiClient.delete(`/messenger/scheduled/${id}`).then((r) => r.data),

  /* users / blocks / privacy */
  searchUsers: (q: string) => apiClient.get<ApiResponse<MessengerParticipant[]>>('/messenger/users/search', { params: { q } }).then((r) => r.data),
  userProfile: (id: number) => apiClient.get<ApiResponse<UserProfile>>(`/messenger/users/${id}`).then((r) => r.data),
  block: (id: number, reason?: string) => apiClient.post(`/messenger/users/${id}/block`, { reason }).then((r) => r.data),
  unblock: (id: number) => apiClient.delete(`/messenger/users/${id}/block`).then((r) => r.data),
  blocks: () => apiClient.get<ApiResponse<{ id: number; blockerId: number; blockedId: number; reason?: string | null; blocked?: MessengerParticipant }[]>>('/messenger/blocks').then((r) => r.data),
  privacy: () => apiClient.get<ApiResponse<PrivacySettings>>('/messenger/privacy').then((r) => r.data),
  updatePrivacy: (payload: Partial<PrivacySettings>) => apiClient.put<ApiResponse<PrivacySettings>>('/messenger/privacy', payload).then((r) => r.data),

  /* polls */
  createPoll: (conversationId: number, payload: { question: string; options: string[]; isAnonymous?: boolean; multipleChoice?: boolean; closesAt?: string | null }) =>
    apiClient.post<ApiResponse<MessengerMessage>>(`/messenger/conversations/${conversationId}/polls`, payload).then((r) => r.data),
  votePoll: (pollId: number, optionId: number) => apiClient.post(`/messenger/polls/${pollId}/vote`, { optionId }).then((r) => r.data),
  closePoll: (pollId: number) => apiClient.post(`/messenger/polls/${pollId}/close`).then((r) => r.data),

  /* reports */
  reportMessage: (messageId: number, reason: string) => apiClient.post(`/messenger/messages/${messageId}/report`, { reason }).then((r) => r.data),
  reports: () => apiClient.get('/messenger/reports').then((r) => r.data),
  resolveReport: (id: number, status: 'resolved' | 'dismissed') => apiClient.patch(`/messenger/reports/${id}`, { status }).then((r) => r.data),

  /* presence / school groups / search */
  presence: () => apiClient.get<ApiResponse<Record<string, PresenceEntry>>>('/messenger/presence').then((r) => r.data),
  schoolGroups: () => apiClient.get<ApiResponse<SchoolGroupTemplate[]>>('/messenger/conversations/school-groups').then((r) => r.data),
  createSchoolGroup: (payload: { sourceType: string; sourceId: number | null; name?: string }) =>
    apiClient.post<ApiResponse<MessengerConversation>>('/messenger/conversations/school-group', payload).then((r) => r.data),
  syncSchoolGroup: (conversationId: number) => apiClient.post(`/messenger/conversations/${conversationId}/sync-school-group`).then((r) => r.data),
  globalSearch: (q: string, type: string = 'all') =>
    apiClient.get<ApiResponse<SearchResult>>('/messenger/conversations/search', { params: { q, type } }).then((r) => r.data),
};
