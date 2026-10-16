package com.ecoquest.media;

import java.io.IOException;

/** Object storage abstraction. Keys are prefixed with incoming/, public/ or private/. */
interface MediaStorage {

    void put(String key, byte[] data, String contentType) throws IOException;

    byte[] get(String key) throws IOException;

    void delete(String key);
}
