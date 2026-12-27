// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'handover3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Handover3 _$Handover3FromJson(Map<String, dynamic> json) => Handover3(
  role: HandoverRole.fromJson(json['role'] as String),
  name: json['name'] as String,
  phone: json['phone'] as String?,
);

Map<String, dynamic> _$Handover3ToJson(Handover3 instance) => <String, dynamic>{
  'role': instance.role,
  'name': instance.name,
  'phone': instance.phone,
};
