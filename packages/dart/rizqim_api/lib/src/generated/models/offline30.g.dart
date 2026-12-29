// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'offline30.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Offline30 _$Offline30FromJson(Map<String, dynamic> json) => Offline30(
  localNumber: json['local_number'] as String?,
  createdAt: json['created_at'] as String?,
  syncedAt: json['synced_at'] as String?,
  flags: (json['flags'] as List<dynamic>)
      .map((e) => Flags32.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Offline30ToJson(Offline30 instance) => <String, dynamic>{
  'local_number': instance.localNumber,
  'created_at': instance.createdAt,
  'synced_at': instance.syncedAt,
  'flags': instance.flags,
};
