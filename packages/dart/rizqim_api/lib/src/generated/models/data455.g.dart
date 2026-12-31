// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data455.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data455 _$Data455FromJson(Map<String, dynamic> json) => Data455(
  silent: json['silent'] as bool,
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches9.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data455ToJson(Data455 instance) => <String, dynamic>{
  'silent': instance.silent,
  'branches': instance.branches,
};
