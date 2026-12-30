/**
 * @param {{ email: string, role: string, invited_by: string|null }} invitation
 */
export function describeInvitation({ email, role, invited_by: inviter }) {
    return `${inviter ?? 'Somebody'} invited ${email} as ${role === 'owner' ? 'an owner' : 'a member'}.`;
}
