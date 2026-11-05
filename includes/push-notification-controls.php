<section id="pushNotificationControls" class="hidden mb-6 rounded-2xl border border-blue-100 bg-blue-50 p-4 dark:border-blue-900/50 dark:bg-blue-950/30" aria-labelledby="push-notification-title">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 id="push-notification-title" class="font-bold text-slate-900 dark:text-white">Browser notifications</h2>
            <p id="pushNotificationStatus" class="mt-1 text-xs text-slate-600 dark:text-slate-300">Receive computer or mobile system notifications even when this tab is in the background. Enable them, then use Send test.</p>
        </div>
        <div class="flex shrink-0 gap-2">
            <button id="pushEnableButton" type="button" onclick="enablePushNotifications()" class="rounded-xl bg-blue-900 px-4 py-2 text-sm font-bold text-white hover:bg-blue-800">
                Enable
            </button>
            <button id="pushDisableButton" type="button" onclick="disablePushNotifications()" class="hidden rounded-xl bg-white px-4 py-2 text-sm font-bold text-slate-700 shadow-sm hover:bg-slate-100 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
                Disable
            </button>
            <button id="pushTestButton" type="button" onclick="testPushNotifications()" class="hidden rounded-xl bg-white px-4 py-2 text-sm font-bold text-blue-900 shadow-sm hover:bg-blue-100 dark:bg-slate-800 dark:text-blue-300 dark:hover:bg-slate-700">
                Send test
            </button>
        </div>
    </div>
</section>