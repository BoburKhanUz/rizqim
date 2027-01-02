// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'kinds.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Kinds _$KindsFromJson(Map<String, dynamic> json) => Kinds(
  key: StoreFormat.fromJson(json['key'] as String),
  label: json['label'] as String,
);

Map<String, dynamic> _$KindsToJson(Kinds instance) => <String, dynamic>{
  'key': instance.key,
  'label': instance.label,
};
