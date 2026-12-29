// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'courier9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Courier9 _$Courier9FromJson(Map<String, dynamic> json) => Courier9(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  active: json['active'] as bool,
);

Map<String, dynamic> _$Courier9ToJson(Courier9 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'active': instance.active,
};
