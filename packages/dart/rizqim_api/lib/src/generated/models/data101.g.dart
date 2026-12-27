// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data101.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data101 _$Data101FromJson(Map<String, dynamic> json) => Data101(
  targets: (json['targets'] as List<dynamic>)
      .map((e) => Targets.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data101ToJson(Data101 instance) => <String, dynamic>{
  'targets': instance.targets,
};
