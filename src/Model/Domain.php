<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class Domain extends Model
{
    /**
     * @param list<DnsRecord>|null $records
     */
    public function __construct(
        /** Always "domain". */
        public readonly string $object,
        /** Unique id, starts with `dom_`. */
        public readonly string $id,
        public readonly string $name,
        /** One of `not_started`, `pending`, `verified`, `temporary_failure`, `failed`. */
        public readonly string $status,
        public readonly string $region,
        public readonly bool $sending,
        public readonly bool $receiving,
        /** The DNS host, detected from the nameservers. */
        public readonly ?string $dnsProvider,
        public readonly bool $openTracking,
        public readonly bool $clickTracking,
        /** One of `opportunistic`, `enforced`. */
        public readonly string $tls,
        public readonly ?string $trackingSubdomain,
        /** The MAIL FROM domain, e.g. send.mail.acme.com. */
        public readonly string $returnPath,
        /** One of `shared`, `dedicated`. */
        public readonly string $ipPool,
        public readonly ?string $dedicatedIpId,
        public readonly string $createdAt,
        public readonly ?string $lastCheckedAt,
        public readonly ?string $verifiedAt,
        /** The DNS records to publish. Left out of lists. */
        public readonly ?array $records,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            object: $d->string('object'),
            id: $d->string('id'),
            name: $d->string('name'),
            status: $d->string('status'),
            region: $d->string('region'),
            sending: $d->bool('sending'),
            receiving: $d->bool('receiving'),
            dnsProvider: $d->nullableString('dns_provider'),
            openTracking: $d->bool('open_tracking'),
            clickTracking: $d->bool('click_tracking'),
            tls: $d->string('tls'),
            trackingSubdomain: $d->nullableString('tracking_subdomain'),
            returnPath: $d->string('return_path'),
            ipPool: $d->string('ip_pool'),
            dedicatedIpId: $d->nullableString('dedicated_ip_id'),
            createdAt: $d->string('created_at'),
            lastCheckedAt: $d->nullableString('last_checked_at'),
            verifiedAt: $d->nullableString('verified_at'),
            records: $d->nullableList('records', DnsRecord::class),
        ), $data);
    }
}
