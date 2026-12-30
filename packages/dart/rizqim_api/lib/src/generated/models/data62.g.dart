// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data62.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data62 _$Data62FromJson(Map<String, dynamic> json) => Data62(
  state: DeliveryState.fromJson(json['state'] as String),
  version: (json['version'] as num).toInt(),
);

Map<String, dynamic> _$Data62ToJson(Data62 instance) => <String, dynamic>{
  'state': instance.state,
  'version': instance.version,
};
