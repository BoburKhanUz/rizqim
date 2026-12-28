// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'handover.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Handover _$HandoverFromJson(Map<String, dynamic> json) => Handover(
  role: HandoverRole.fromJson(json['role'] as String),
  name: json['name'] as String,
  phone: json['phone'] as String?,
);

Map<String, dynamic> _$HandoverToJson(Handover instance) => <String, dynamic>{
  'role': instance.role,
  'name': instance.name,
  'phone': instance.phone,
};
