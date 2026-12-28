// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data125.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data125 _$Data125FromJson(Map<String, dynamic> json) => Data125(
  targets: (json['targets'] as List<dynamic>)
      .map((e) => Targets.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data125ToJson(Data125 instance) => <String, dynamic>{
  'targets': instance.targets,
};
