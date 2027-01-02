// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data249.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data249 _$Data249FromJson(Map<String, dynamic> json) => Data249(
  created: (json['created'] as num).toInt(),
  repriced: (json['repriced'] as num).toInt(),
  already: json['already'] as bool,
);

Map<String, dynamic> _$Data249ToJson(Data249 instance) => <String, dynamic>{
  'created': instance.created,
  'repriced': instance.repriced,
  'already': instance.already,
};
