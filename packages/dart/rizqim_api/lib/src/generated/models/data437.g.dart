// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data437.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data437 _$Data437FromJson(Map<String, dynamic> json) => Data437(
  silent: json['silent'] as bool,
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data437ToJson(Data437 instance) => <String, dynamic>{
  'silent': instance.silent,
  'branches': instance.branches,
};
