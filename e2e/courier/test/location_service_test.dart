import 'dart:convert';

import 'package:courier_data/courier_data.dart';
import 'package:test/test.dart';

import 'support/location.dart';

/// `LocationService.encode` is a copy of the phone's `IngestCodec.encode` (Kotlin); this holds the copy to the figures of
/// `IngestCodecTest.kt`. When one of the two changes, both tests do.
void main() {
  final DateTime sentAt = DateTime.fromMillisecondsSinceEpoch(1800000015250);

  test('the body of a batch, byte for byte', () {
    final String body = LocationService.encode(const <Fix>[
      Fix(41.311081, 69.240562, ago: 15.25, acc: 12.34, spd: 4.26, hdg: 271.6),
      Fix(41.3112, 69.2407, ago: 5.25, acc: 9, bat: null, mock: true),
    ], sentAt);
    expect(
      body,
      '{"points":['
      '{"t":"2027-01-15T08:00:00.000Z","lat":41.311081,"lng":69.240562,'
      '"acc":12.3,"spd":4.3,"hdg":272,"bat":64},'
      '{"t":"2027-01-15T08:00:10.000Z","lat":41.311200,"lng":69.240700,'
      '"acc":9.0,"mock":true}'
      '],"sent_at":"2027-01-15T08:00:15.250Z"}',
    );
    expect(jsonDecode(body), isA<Json>());
  });

  test('a sign of life, and standing still', () {
    expect(
      LocationService.encode(const <Fix>[], sentAt),
      '{"points":[],"sent_at":"2027-01-15T08:00:15.250Z"}',
    );
    expect(
      LocationService.encode(const <Fix>[], sentAt, still: true),
      '{"points":[],"still":true,"sent_at":"2027-01-15T08:00:15.250Z"}',
    );
  });
}
