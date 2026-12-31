// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data461.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data461 _$Data461FromJson(Map<String, dynamic> json) => Data461(
  silent: json['silent'] as bool,
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches9.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data461ToJson(Data461 instance) => <String, dynamic>{
  'silent': instance.silent,
  'branches': instance.branches,
};
