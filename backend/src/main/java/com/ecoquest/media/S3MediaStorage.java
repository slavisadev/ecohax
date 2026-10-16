package com.ecoquest.media;

import java.net.URI;
import org.springframework.beans.factory.annotation.Value;
import org.springframework.boot.autoconfigure.condition.ConditionalOnProperty;
import org.springframework.stereotype.Component;
import software.amazon.awssdk.core.sync.RequestBody;
import software.amazon.awssdk.regions.Region;
import software.amazon.awssdk.services.s3.S3Client;

/** S3 or S3-compatible storage; credentials come from the default AWS provider chain. */
@Component
@ConditionalOnProperty(name = "ecoquest.storage.type", havingValue = "s3")
class S3MediaStorage implements MediaStorage {

    private final S3Client s3;
    private final String bucket;

    S3MediaStorage(@Value("${ecoquest.storage.s3.bucket}") String bucket,
                   @Value("${ecoquest.storage.s3.region}") String region,
                   @Value("${ecoquest.storage.s3.endpoint:}") String endpoint) {
        var builder = S3Client.builder().region(Region.of(region));
        if (!endpoint.isBlank()) {
            builder.endpointOverride(URI.create(endpoint)).forcePathStyle(true);
        }
        this.s3 = builder.build();
        this.bucket = bucket;
    }

    @Override
    public void put(String key, byte[] data, String contentType) {
        s3.putObject(b -> b.bucket(bucket).key(key).contentType(contentType), RequestBody.fromBytes(data));
    }

    @Override
    public byte[] get(String key) {
        return s3.getObjectAsBytes(b -> b.bucket(bucket).key(key)).asByteArray();
    }

    @Override
    public void delete(String key) {
        s3.deleteObject(b -> b.bucket(bucket).key(key));
    }
}
