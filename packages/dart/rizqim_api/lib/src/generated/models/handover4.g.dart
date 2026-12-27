// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'handover4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Handover4 _$Handover4FromJson(Map<String, dynamic> json) => Handover4(
  role: HandoverRole.fromJson(json['role'] as String),
  name: json['name'] as String,
  phone: json['phone'] as String?,
);

Map<String, dynamic> _$Handover4ToJson(Handover4 instance) => <String, dynamic>{
  'role': instance.role,
  'name': instance.name,
  'phone': instance.phone,
};
