// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'after_count.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

AfterCount _$AfterCountFromJson(Map<String, dynamic> json) => AfterCount(
  receipts: (json['receipts'] as List<dynamic>)
      .map((e) => Receipts.fromJson(e as Map<String, dynamic>))
      .toList(),
  writeoffs: (json['writeoffs'] as List<dynamic>)
      .map((e) => Writeoffs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$AfterCountToJson(AfterCount instance) =>
    <String, dynamic>{
      'receipts': instance.receipts,
      'writeoffs': instance.writeoffs,
    };
