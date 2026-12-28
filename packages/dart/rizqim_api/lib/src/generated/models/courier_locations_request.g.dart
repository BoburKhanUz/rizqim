// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'courier_locations_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

CourierLocationsRequest _$CourierLocationsRequestFromJson(
  Map<String, dynamic> json,
) => CourierLocationsRequest(
  points: (json['points'] as List<dynamic>)
      .map((e) => Points.fromJson(e as Map<String, dynamic>))
      .toList(),
  sentAt: DateTime.parse(json['sent_at'] as String),
  still: json['still'] as bool?,
);

Map<String, dynamic> _$CourierLocationsRequestToJson(
  CourierLocationsRequest instance,
) => <String, dynamic>{
  'points': instance.points,
  'still': instance.still,
  'sent_at': instance.sentAt.toIso8601String(),
};
