// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'courier_sync_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

CourierSyncRequest _$CourierSyncRequestFromJson(Map<String, dynamic> json) =>
    CourierSyncRequest(
      deviceUuid: json['device_uuid'] as String,
      sentAt: DateTime.parse(json['sent_at'] as String),
      ops: (json['ops'] as List<dynamic>)
          .map((e) => Ops.fromJson(e as Map<String, dynamic>))
          .toList(),
    );

Map<String, dynamic> _$CourierSyncRequestToJson(CourierSyncRequest instance) =>
    <String, dynamic>{
      'device_uuid': instance.deviceUuid,
      'sent_at': instance.sentAt.toIso8601String(),
      'ops': instance.ops,
    };
