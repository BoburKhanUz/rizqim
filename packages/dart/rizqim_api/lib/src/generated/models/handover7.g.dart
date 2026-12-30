// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'handover7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Handover7 _$Handover7FromJson(Map<String, dynamic> json) => Handover7(
  role: HandoverRole.fromJson(json['role'] as String),
  name: json['name'] as String,
  phone: json['phone'] as String?,
);

Map<String, dynamic> _$Handover7ToJson(Handover7 instance) => <String, dynamic>{
  'role': instance.role,
  'name': instance.name,
  'phone': instance.phone,
};
