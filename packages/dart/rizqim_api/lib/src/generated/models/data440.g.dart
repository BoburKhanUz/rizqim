// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data440.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data440 _$Data440FromJson(Map<String, dynamic> json) => Data440(
  silent: json['silent'] as bool,
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data440ToJson(Data440 instance) => <String, dynamic>{
  'silent': instance.silent,
  'branches': instance.branches,
};
