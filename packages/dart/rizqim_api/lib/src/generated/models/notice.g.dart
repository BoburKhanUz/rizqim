// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'notice.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Notice _$NoticeFromJson(Map<String, dynamic> json) => Notice(
  id: json['id'] as String,
  deviceName: json['device_name'] as String?,
  platform: json['platform'] as String?,
  signedInAt: json['signed_in_at'] as String,
);

Map<String, dynamic> _$NoticeToJson(Notice instance) => <String, dynamic>{
  'id': instance.id,
  'device_name': instance.deviceName,
  'platform': instance.platform,
  'signed_in_at': instance.signedInAt,
};
