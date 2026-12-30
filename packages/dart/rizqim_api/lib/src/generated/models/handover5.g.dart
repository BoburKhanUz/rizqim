// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'handover5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Handover5 _$Handover5FromJson(Map<String, dynamic> json) => Handover5(
  role: HandoverRole.fromJson(json['role'] as String),
  name: json['name'] as String,
  phone: json['phone'] as String?,
);

Map<String, dynamic> _$Handover5ToJson(Handover5 instance) => <String, dynamic>{
  'role': instance.role,
  'name': instance.name,
  'phone': instance.phone,
};
