// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data100.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data100 _$Data100FromJson(Map<String, dynamic> json) => Data100(
  targets: (json['targets'] as List<dynamic>)
      .map((e) => Targets.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data100ToJson(Data100 instance) => <String, dynamic>{
  'targets': instance.targets,
};
