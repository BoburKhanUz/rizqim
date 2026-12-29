// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'points.dart';

part 'courier_locations_request.g.dart';

/// POST /courier/locations (7.2, 7.5): where the phone was. Only a body that no version of the app sends is a 422 (the app.
/// drops that batch); a point that is merely of no use (too old, too rough, too fast, mock) is left out of `accepted`.
/// and nothing else happens. The body is at most 16 KB (413), plain or gzip.
@JsonSerializable()
class CourierLocationsRequest {
  const CourierLocationsRequest({
    required this.points,
    required this.sentAt,
    this.still,
  });

  factory CourierLocationsRequest.fromJson(Map<String, Object?> json) =>
      _$CourierLocationsRequestFromJson(json);

  /// Oldest first, at most 50. Empty: the phone is there and has nothing to say (the signal alone).
  final List<Points> points;

  /// true: the phone has not moved since the last point it sent: the server takes that point as true now. Left.
  /// out = false.
  final bool? still;

  /// The phone's clock when the batch left, written anew at every try: the server shifts every `t` by the.
  /// difference.
  @JsonKey(name: 'sent_at')
  final DateTime sentAt;

  Map<String, Object?> toJson() => _$CourierLocationsRequestToJson(this);
}
