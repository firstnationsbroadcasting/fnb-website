# Deployment

This guide covers updating a local Compose site and publishing it to S3.
ECS/RDS/shared-storage deployment is not yet documented. For installation and
restore, see the [README](../README.md).

## Update a local site

```sh
./backup.sh
git pull --ff-only
./start.sh --build
./scripts/compose exec -T app vendor/bin/drush updatedb -y
```

Local edits to `config/static-publish.yml` stay in place unless the update changes
that file, in which case Git stops and you need to merge them. Rebuilding drops
any AWS credentials held by the publisher.

## Static publishing from a local Compose site to S3

This section covers publishing from the local Docker Compose site only.

### Settings

In `config/static-publish.yml`:

| Setting | Value |
| --- | --- |
| `site.source_url` | `http://app:8080` (the site as seen from the publisher container; not `localhost`) |
| `site.source_host` | `localhost` |
| `site.public_url` | The public origin, served from the domain root |
| `aws.*` | Region, bucket, prefix and CloudFront distribution ID |
| `publish.enabled` | `true` to allow publishing to S3 |

News expiration is evaluated during export and checked again by the News page JavaScript in the configured Drupal timezone. An already-open static page hides expired stories on its next check and excludes them from search. Republish to remove expired story markup from the generated HTML. Editor-only Add News and Delete Expired actions are not included in anonymous static output.

No restart is normally needed. If a container still shows the old file (some
editors replace the file when saving), restart both services:

```sh
./scripts/compose restart app publisher
./scripts/compose exec -T publisher cat /app/config/static-publish.yml
```

### Credentials with aws-vault

Use [aws-vault](https://github.com/99designs/aws-vault) with the
`larrakia-deployer` profile. It supplies temporary credentials as environment
variables, which `compose.yaml` passes to the `publisher` service only. Do not
write keys into the project.

Run from the site folder:

```sh
aws-vault exec larrakia-deployer --duration=1h -- \
  ./scripts/compose up -d --no-deps --force-recreate publisher
```

Check the identity and what is already at the destination (read-only):

```sh
./scripts/compose exec -T publisher aws sts get-caller-identity
./scripts/compose exec -T publisher aws s3 ls s3://BUCKET/PREFIX/ --recursive
```

Then, at `/admin/content/site/publish`:

1. Choose **Export only**, download the result and check it.
2. Choose **Publish to S3**. With `delete_obsolete_files: true`, files under the
   prefix that are not in the export are deleted.

When finished, recreate the publisher without credentials:

```sh
./scripts/compose up -d --no-deps --force-recreate publisher
```

Notes:

- Run that last command from a terminal that has no AWS credentials set.
- The credentials expire. If publishing fails after a while, run the
  `aws-vault exec` command again and submit a new job. The duration allowed
  depends on the profile's role settings.
- Do not recreate the publisher while a job is queued or running.
- Until removed, the temporary credentials are visible to anyone on this computer
  who can run `docker inspect`.
- Anything that recreates the publisher from an ordinary terminal (for example
  `./start.sh --build`) drops the credentials.
- IAM permissions needed: see `deploy/static/iam-policy.example.json`.

### Troubleshooting

| Job message | Check |
| --- | --- |
| `Could not export public resource: /` | `source_url` and `source_host`; then `./scripts/compose logs publisher app` |
| `Publishing settings changed after submission` | Restart `app` and `publisher` so both read the same file, then submit again |
| `S3 upload failed` | Credentials expired or missing, or IAM permissions |

### Hosting requirements

The public domain must serve the prefix at its root, with directory requests
mapped to `index.html` (see `deploy/static/cloudfront-routing.js`). Live TV and
the programme guide use `/quickroll4/`, which a plain S3 / CloudFront setup does
not provide.
