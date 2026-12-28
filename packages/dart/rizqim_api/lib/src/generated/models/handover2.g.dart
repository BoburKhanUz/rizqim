// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'handover2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Handover2 _$Handover2FromJson(Map<String, dynamic> json) => Handover2(
  role: HandoverRole.fromJson(json['role'] as String),
  name: json['name'] as String,
  phone: json['phone'] as String?,
);

Map<String, dynamic> _$Handover2ToJson(Handover2 instance) => <String, dynamic>{
  'role': instance.role,
  'name': instance.name,
  'phone': instance.phone,
};
