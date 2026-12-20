const common = ['general', 'meta', 'reports', 'group_api_consent', 'changelog']
const dashboard = [...common, 'applications', 'auth', 'characters', 'changelog', 'dashboard', 'forms', 'groups/common', 'groups/dashboard', 'groups/index', 'navigation', 'notifications', 'runs/search', 'settings']

// Include modal and shared-component dictionaries, not just the page's visible labels.
const features = {
    'Reports/Create': [],
    'Reports/Index': [],
    'Admin/Index': [],
    'Admin/ApprovedApplicationSites': ['approved_sites', 'groups/activities', 'runs', 'my_runs'],
    'Admin/Changelog/Index': [],
    'Admin/Changelog/Edit': ['rich_text'],
    'Admin/Events/Index': ['site_events'],
    'Admin/Events/Edit': ['site_events'],
    'Admin/Forms/Index': [],
    'Admin/Forms/Edit': ['rich_text'],
    'Admin/Forms/Responses': [],
    'Admin/Reports': [],
    'Admin/Reports/Show': [],
    'Admin/ActivityTypes': ['admin/activity_types'],
    'Admin/ActivityTypesCreate': ['admin/activity_types'],
    'Admin/ActivityTypesEdit': ['admin/activity_types'],
    'Admin/AuditLog': ['audit_log', 'site_events'],
    'Admin/CharacterData': ['admin/character_classes', 'admin/character_definitions', 'admin/phantom_jobs'],
    'Admin/CharacterTransfer': ['admin/character_transfer'],
    'Admin/DiscordGuildIntegrations': ['admin/discord_guild_links'],
    'Admin/FeaturedGroups': ['admin/featured_groups'],
    'Admin/FflogsPlayground': ['admin/fflogs_playground'],
    'Admin/Integrations': ['admin/integrations'],
    'Admin/Quotas': ['admin/quotas'],
    'Admin/SystemData': ['admin/bozja_data', 'admin/raid_positions', 'admin/system_data'],
    'Admin/SystemNotifications': ['admin/system_notifications'],
    'Dashboard/Account/MyApplications': ['calendar', 'groups/activities', 'party_finder', 'runs'],
    'Dashboard/Account/MyCharacters': [],
    'Dashboard/Account/Notifications': ['group_invitations'],
    'Profile/Show': ['groups/activities', 'profile'],
    'Profile/Private': ['profile'],
    'Profile/Public': ['groups/activities', 'profile'],
    'Dashboard/Groups/Activities/Create': ['groups/activities'],
    'Dashboard/Groups/Activities/CreateRun': ['groups/activities'],
    'Dashboard/Groups/Activities/Edit': ['groups/activities'],
    'Dashboard/Groups/Activities/Index': ['calendar', 'group_invitations', 'groups/activities', 'groups/shortcuts', 'runs'],
    'Dashboard/Groups/Activities/Show': ['audit_log', 'groups/activities', 'groups/members', 'party_finder', 'run_operations'],
    'Dashboard/Groups/Activities/RosterEditor': ['audit_log', 'groups/activities', 'groups/members', 'party_finder', 'run_operations'],
    'Dashboard/Groups/Availability': ['groups/availability'],
    'Dashboard/Groups/CommunityDashboard': ['group_invitations', 'groups/activities', 'groups/common', 'groups/notifications', 'runs'],
    'Dashboard/Groups/GroupProfile': ['groups/activities', 'groups/common', 'groups/notifications'],
    'Dashboard/Groups/Content/Index': ['rich_text'],
    'Dashboard/Groups/Index': ['groups/common', 'groups/notifications'],
    'Dashboard/Groups/Leaderboard': ['groups/leaderboard'],
    'Dashboard/Groups/LegacyLeaderboard': ['groups/legacy_leaderboard'],
    'Dashboard/Groups/Members/Index': ['audit_log', 'groups/access', 'groups/common', 'groups/members'],
    'Dashboard/Groups/Members/PastParticipants': ['audit_log', 'groups/access', 'groups/common', 'groups/members'],
    'Dashboard/Groups/MembershipApplicationForm/Edit': ['groups/access', 'groups/membership_applications'],
    'Dashboard/Groups/MembershipApplications/Index': ['groups/access', 'groups/membership_applications'],
    'Dashboard/Groups/MembershipRequests/Index': ['groups/membership_applications'],
    'Dashboard/Groups/Resources/Index': ['groups/resources'],
    'Dashboard/Groups/Resources/Manage': ['groups/resources', 'rich_text'],
    'Dashboard/Groups/Settings/Index': ['audit_log', 'group_api_settings', 'groups/access', 'groups/common', 'groups/discord', 'groups/settings', 'groups/shortcuts'],
    'Dashboard/Groups/Settings/Sharing': ['groups/settings'],
    'Dashboard/Groups/StaticDashboard': ['groups/common', 'groups/notifications'],
    'Dashboard/Groups/Statistics': ['groups/statistics'],
    'Dashboard/Runs/Index': ['groups/activities', 'my_runs', 'runs'],
    'Dashboard/Account/MyCalendar': ['calendar', 'groups/activities', 'groups/shortcuts', 'my_runs', 'runs'],
    'Dashboard/Settings/Index': [],
    'Groups/Activities/Application': ['groups/activities'],
    'Groups/Invite': ['group_invitations', 'groups/activities', 'groups/invite', 'groups/notifications', 'runs'],
    'Groups/Activities/ApplicationConfirmation': ['calendar', 'groups/activities'],
    'Groups/Activities/NonApplicationOverview': ['calendar', 'groups/activities', 'runs', 'run_operations'],
    'Groups/Activities/Overview': ['calendar', 'groups/activities', 'runs', 'run_operations'],
    'Groups/MembershipApplications/Create': ['groups/membership_applications'],
    'V2/Groups/Create': ['groups/common'],
}

const standalone = {
    'V2/Characters/Claim': ['auth', 'characters', 'changelog', 'dashboard', 'groups/activities', 'groups/common', 'groups/dashboard', 'groups/index', 'navigation', 'notifications', 'runs/search', 'settings'],
    'V2/Characters/Create': ['auth', 'characters', 'changelog', 'dashboard', 'groups/activities', 'groups/common', 'groups/dashboard', 'groups/index', 'navigation', 'notifications', 'runs/search', 'settings'],
    'V2/Home': ['auth', 'characters', 'changelog', 'dashboard', 'groups/activities', 'groups/common', 'groups/dashboard', 'groups/index', 'navigation', 'notifications', 'runs', 'runs/search', 'settings'],
    'Forms/Show': ['forms'],
    'auth/Banned': [],
    'Resources/Show': ['groups/resources'],
    Home: ['auth', 'groups/activities', 'landing'],
    'Legal/CookiesPolicy': ['legal'],
    'Legal/PrivacyPolicy': ['legal'],
    'auth/ForgotPassword': ['auth', 'xivplugin', 'navigation'],
    'auth/LinkSocial': ['auth', 'xivplugin', 'navigation'],
    'auth/Login': ['auth', 'xivplugin', 'navigation'],
    'auth/Register': ['auth', 'xivplugin', 'navigation'],
    'auth/ResetPassword': ['auth', 'xivplugin', 'navigation'],
    'auth/VerifyEmail': ['auth', 'xivplugin', 'navigation'],
    'auth/XivPlugin/Authorize': ['auth', 'xivplugin', 'navigation'],
    'auth/XivPlugin/DeviceCode': ['auth', 'xivplugin', 'navigation'],
}

export function pageNamespaces(name, application = 'main') {
    if (application === 'calculator' && name === 'Home') return ['auth', 'calculator', 'navigation']
    if (application === 'planner' && name === 'Home') return ['auth', 'general', 'navigation', 'planner']
    if (application === 'main') {
        const namespaces = Object.hasOwn(standalone, name) ? [...common, ...standalone[name]]
            : Object.hasOwn(features, name) ? [...new Set([...dashboard, ...features[name]])] : null
        if (namespaces) {
            if (namespaces.includes('dashboard')) namespaces.push('medas_tour', 'groups/activities', 'my_runs', 'runs')
            if (name.startsWith('Dashboard/Groups/')) namespaces.push('groups/notifications', 'group_invitations')
            if (namespaces.includes('groups/activities') || namespaces.includes('groups/resources')) namespaces.push('holsters')
            if (namespaces.includes('groups/activities')) namespaces.push('external_runs')
            if (namespaces.includes('groups/resources')) namespaces.push('xivgear')
            return [...new Set(namespaces)]
        }
    }
    throw new Error(`Translation namespaces are not configured for ${application}:${name}`)
}
