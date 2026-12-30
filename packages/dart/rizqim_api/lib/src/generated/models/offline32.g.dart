// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'offline32.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Offline32 _$Offline32FromJson(Map<String, dynamic> json) => Offline32(
  localNumber: json['local_number'] as String?,
  createdAt: json['created_at'] as String?,
  syncedAt: json['synced_at'] as String?,
  flags: (json['flags'] as List<dynamic>)
      .map((e) => Flags37.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Offline32ToJson(Offline32 instance) => <String, dynamic>{
  'local_number': instance.localNumber,
  'created_at': instance.createdAt,
  'synced_at': instance.syncedAt,
  'flags': instance.flags,
};
