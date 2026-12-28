// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data128.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data128 _$Data128FromJson(Map<String, dynamic> json) => Data128(
  copied: (json['copied'] as List<dynamic>)
      .map((e) => Copied.fromJson(e as Map<String, dynamic>))
      .toList(),
  skipped: (json['skipped'] as List<dynamic>)
      .map((e) => Skipped.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data128ToJson(Data128 instance) => <String, dynamic>{
  'copied': instance.copied,
  'skipped': instance.skipped,
};
