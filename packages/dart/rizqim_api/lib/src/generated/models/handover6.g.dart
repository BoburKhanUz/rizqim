// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'handover6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Handover6 _$Handover6FromJson(Map<String, dynamic> json) => Handover6(
  role: HandoverRole.fromJson(json['role'] as String),
  name: json['name'] as String,
  phone: json['phone'] as String?,
);

Map<String, dynamic> _$Handover6ToJson(Handover6 instance) => <String, dynamic>{
  'role': instance.role,
  'name': instance.name,
  'phone': instance.phone,
};
