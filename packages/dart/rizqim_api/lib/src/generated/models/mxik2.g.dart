// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'mxik2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Mxik2 _$Mxik2FromJson(Map<String, dynamic> json) => Mxik2(
  package: Package.fromJson(json['package'] as Map<String, dynamic>),
  hall: Hall.fromJson(json['hall'] as Map<String, dynamic>),
  extra: Extra.fromJson(json['extra'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Mxik2ToJson(Mxik2 instance) => <String, dynamic>{
  'package': instance.package,
  'hall': instance.hall,
  'extra': instance.extra,
};
