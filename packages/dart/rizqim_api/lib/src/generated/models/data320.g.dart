// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data320.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data320 _$Data320FromJson(Map<String, dynamic> json) => Data320(
  already: json['already'] as bool,
  writeoff: Writeoff2.fromJson(json['writeoff'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data320ToJson(Data320 instance) => <String, dynamic>{
  'already': instance.already,
  'writeoff': instance.writeoff,
};
