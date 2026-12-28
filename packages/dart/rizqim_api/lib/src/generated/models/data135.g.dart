// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data135.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data135 _$Data135FromJson(Map<String, dynamic> json) => Data135(
  targets: (json['targets'] as List<dynamic>)
      .map((e) => Targets.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data135ToJson(Data135 instance) => <String, dynamic>{
  'targets': instance.targets,
};
