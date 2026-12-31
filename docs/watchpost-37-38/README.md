# Project deletion and working paper notifications

Both incidents reproduced on `main` at `d9f1cad`, the release recorded by Watchpost. The checks below ran on 31 December 2026 using disposable MySQL databases and fictional records. All screenshots come from the local staff panel in Orca. Neither event had a hosted screenshot.

| Staff action | Before | With the fix |
|---|---|---|
| Confirm **Hapus Proyek** | HTTP 500 even though the project had been removed | The list updates and the deletion is recorded. A failed audit write rolls back the deletion. |
| Submit a working paper for review | An unreadable browser registration failed its queue job | The job skips that device, logs a warning and keeps the registration. |
| Open device settings or register again | Both requests could return HTTP 500 | Settings show an inactive device. Its owner can replace the subscription. |

## Project deletion

[Watchpost 37](https://watchpost.kisantra.com/errors/37) recorded event 95 on 30 December at 22:52 WITA. The browser trail followed **Projects → Actions → Hapus → Ya, Hapus**. The final Livewire request tried to insert `project_deleted` into `user_activities`.

The [Project model](../../app/Models/Project.php) records the activity after deleting the row. Eloquent retains the deleted model's ID. [Trackable](../../app/Traits/Trackable.php) used it for both the historical subject and a foreign key that requires a live project. MySQL rejected that new row. The existing `ON DELETE SET NULL` rule only covers records already present when the project is deleted.

[![Project deletion confirmation with the selected project name](confirm.png)](confirm.png)

| Before the fix | After confirming the same action on a fresh sample |
|---|---|
| [![An HTTP 500 dialog replaces the list](delete-before.png)](delete-before.png) | [![Deletion confirmed with two other projects still listed](delete-after.png)](delete-after.png) |

The activity keeps `actionable_type`, `actionable_id`, the client, the actor and the original Indonesian description. Only the deleted project's `project_id` is null. Live projects still get a project link. Existing workspace visibility rules continue to apply.

The [list action](../../app/Livewire/Projects/ProjectListClickup.php) now calls `deleteOrFail()`, which wraps removal and model events in a transaction. A forced audit failure left the project intact. A read-only user received HTTP 403. For a successful deletion, both the custom activity and Spatie's deletion event were present. The list count changed from three to two immediately. Filament recomputes the [sidebar counts on page load](refreshed.png).

**For an earlier failed request**, check the project and the Spatie activity history before retrying. On the old code, the project and its dependent records may already have been removed. This change only affects future requests.

## Working paper notifications

[Watchpost 38](https://watchpost.kisantra.com/errors/38) recorded event 96 on 31 December at 00:19 WITA. [SendWorkingPaperPush](../../app/Jobs/SendWorkingPaperPush.php) sends a separate job for each eligible device after submission, review or return. The trace reached the encrypted subscription in [PushSender](../../app/Services/WebPush/PushSender.php) and stopped with `The MAC is invalid.` before provider delivery.

A test registration written with another application key reproduced the exception. The original cause could be inconsistent web and worker configuration or damage to the saved value. The trace does not distinguish these cases or identify the sheet. The example below shows the P-1 inventory sheet awaiting verification, opened through its notification link.

[![Submitted P-1 sheet with review actions and one saved revision](working-paper.png)](working-paper.png)

[PushDevice](../../app/Models/PushDevice.php) handles `DecryptException` only while reading the encrypted field. It records `Cannot decrypt Web Push subscription.` with the device ID. A worker using an outdated key can skip delivery without removing a valid registration. Provider errors still propagate for retry. Provider-confirmed expiry still removes the matching registration.

The [device controller](../../app/Http/Controllers/PushDeviceController.php) returns a null endpoint for this condition. When an owner registers again, the lookup loads identity and ownership fields only. This prevents Eloquent from trying to decrypt the old subscription during its comparison before saving. The replacement still uses the encrypted cast. Another account received HTTP 409.

| **Notifikasi perangkat ini** before | After pressing **Coba lagi** with the fix |
|---|---|
| [![Generic connection error with a retry button](push-before.png)](push-before.png) | [![Inactive device with guidance for browser notification permissions](push-after.png)](push-after.png) |

Orca denied notification permission. A synthetic registration through the same local API verified that the owner could save the replacement and read its endpoint again. A separate database worker with a different application key completed the job with one warning, no retry and no failed job. The web process still read the original registration. No live push provider was contacted.

### Release checks

1. Deploy the application and restart long-running queue workers. No schema change or data cleanup is required.
2. If the warning appears, verify that web and queue processes load the same intended `APP_KEY` and current configuration cache. Keep keys private. The VAPID keys serve a separate purpose.
3. If a device still cannot be read after configuration is consistent, its owner can allow browser notifications and choose **Account → Notifikasi perangkat ini → Aktifkan notifikasi**. A skipped alert is not replayed. The review remains available in **Kertas Kerja**.

## Regression results

Run the [project access tests](../../tests/Feature/Access/DepartmentProjectAccessTest.php) and [push tests](../../tests/Feature/Projects/WorkingPaperPushTest.php) against a migrated, disposable MySQL database with the Vite assets built.

```sh
vendor/bin/phpunit --filter 'DepartmentProjectAccessTest|WorkingPaperPushTest'
vendor/bin/phpunit
```

| Configuration | Result |
|---|---|
| Upstream `main`, then `main` with the earlier Watchpost fixes | In both runs, five regression cases failed and the read-only control passed. |
| This branch | Six regression and permission checks passed with 44 assertions. Both focused classes passed with 21 tests and 185 assertions. |
| Full branch suite | 513 tests passed with 4,857 assertions. |
| Disposable copy with this fix and PRs [12](https://github.com/Kisantra/project-management/pull/12), [28](https://github.com/Kisantra/project-management/pull/28), [30](https://github.com/Kisantra/project-management/pull/30), [31](https://github.com/Kisantra/project-management/pull/31), [32](https://github.com/Kisantra/project-management/pull/32) and [33](https://github.com/Kisantra/project-management/pull/33) | 562 tests passed with 4,971 assertions. |

PHP 8.4, MySQL 9.6 and Node 22 were used locally. The production Vite build and PHP syntax checks passed.
