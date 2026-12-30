// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data453.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data453 _$Data453FromJson(Map<String, dynamic> json) => Data453(
  silent: json['silent'] as bool,
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches9.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data453ToJson(Data453 instance) => <String, dynamic>{
  'silent': instance.silent,
  'branches': instance.branches,
};
