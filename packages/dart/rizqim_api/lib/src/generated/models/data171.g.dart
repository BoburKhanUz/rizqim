// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data171.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data171 _$Data171FromJson(Map<String, dynamic> json) => Data171(
  targets: (json['targets'] as List<dynamic>)
      .map((e) => Targets.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data171ToJson(Data171 instance) => <String, dynamic>{
  'targets': instance.targets,
};
