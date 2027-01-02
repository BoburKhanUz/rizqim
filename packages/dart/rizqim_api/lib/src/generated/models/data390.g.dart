// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data390.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data390 _$Data390FromJson(Map<String, dynamic> json) => Data390(
  already: json['already'] as bool,
  writeoff: Writeoff2.fromJson(json['writeoff'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data390ToJson(Data390 instance) => <String, dynamic>{
  'already': instance.already,
  'writeoff': instance.writeoff,
};
