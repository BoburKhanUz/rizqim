// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data130.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data130 _$Data130FromJson(Map<String, dynamic> json) => Data130(
  copied: (json['copied'] as List<dynamic>)
      .map((e) => Copied.fromJson(e as Map<String, dynamic>))
      .toList(),
  skipped: (json['skipped'] as List<dynamic>)
      .map((e) => Skipped.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data130ToJson(Data130 instance) => <String, dynamic>{
  'copied': instance.copied,
  'skipped': instance.skipped,
};
