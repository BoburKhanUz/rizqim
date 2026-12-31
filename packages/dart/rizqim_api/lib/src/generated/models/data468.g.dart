// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data468.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data468 _$Data468FromJson(Map<String, dynamic> json) => Data468(
  silent: json['silent'] as bool,
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches9.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data468ToJson(Data468 instance) => <String, dynamic>{
  'silent': instance.silent,
  'branches': instance.branches,
};
