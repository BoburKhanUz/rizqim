// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'courier_decline_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

CourierDeclineRequest _$CourierDeclineRequestFromJson(
  Map<String, dynamic> json,
) => CourierDeclineRequest(
  reason: CourierDeclineRequestReason.fromJson(json['reason'] as String),
  note: json['note'] as String?,
);

Map<String, dynamic> _$CourierDeclineRequestToJson(
  CourierDeclineRequest instance,
) => <String, dynamic>{'reason': instance.reason, 'note': instance.note};
