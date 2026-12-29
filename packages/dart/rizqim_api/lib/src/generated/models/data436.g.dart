// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data436.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data436 _$Data436FromJson(Map<String, dynamic> json) => Data436(
  silent: json['silent'] as bool,
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data436ToJson(Data436 instance) => <String, dynamic>{
  'silent': instance.silent,
  'branches': instance.branches,
};
