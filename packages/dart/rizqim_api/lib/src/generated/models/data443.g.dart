// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data443.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data443 _$Data443FromJson(Map<String, dynamic> json) => Data443(
  silent: json['silent'] as bool,
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches9.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data443ToJson(Data443 instance) => <String, dynamic>{
  'silent': instance.silent,
  'branches': instance.branches,
};
