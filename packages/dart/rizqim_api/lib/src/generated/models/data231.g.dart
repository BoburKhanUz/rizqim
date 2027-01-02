// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data231.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data231 _$Data231FromJson(Map<String, dynamic> json) => Data231(
  created: (json['created'] as num).toInt(),
  repriced: (json['repriced'] as num).toInt(),
  already: json['already'] as bool,
);

Map<String, dynamic> _$Data231ToJson(Data231 instance) => <String, dynamic>{
  'created': instance.created,
  'repriced': instance.repriced,
  'already': instance.already,
};
