// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'fleet2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Fleet2 _$Fleet2FromJson(Map<String, dynamic> json) => Fleet2(
  state: json['state'] as String,
  text: json['text'] as String,
  name: json['name'] as String?,
  phone: json['phone'] as String?,
);

Map<String, dynamic> _$Fleet2ToJson(Fleet2 instance) => <String, dynamic>{
  'state': instance.state,
  'text': instance.text,
  'name': instance.name,
  'phone': instance.phone,
};
