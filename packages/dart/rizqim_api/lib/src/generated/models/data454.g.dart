// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data454.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data454 _$Data454FromJson(Map<String, dynamic> json) => Data454(
  silent: json['silent'] as bool,
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches9.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data454ToJson(Data454 instance) => <String, dynamic>{
  'silent': instance.silent,
  'branches': instance.branches,
};
