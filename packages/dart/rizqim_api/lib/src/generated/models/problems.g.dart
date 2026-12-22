// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'problems.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Problems _$ProblemsFromJson(Map<String, dynamic> json) => Problems(
  mxik: json['mxik'] as String,
  packageCode: json['package_code'] as String?,
  problem: json['problem'] as String,
  text: json['text'] as String,
  replacement: json['replacement'] as String?,
  products: (json['products'] as List<dynamic>)
      .map((e) => Products4.fromJson(e as Map<String, dynamic>))
      .toList(),
  charges: (json['charges'] as List<dynamic>).map((e) => e as String).toList(),
);

Map<String, dynamic> _$ProblemsToJson(Problems instance) => <String, dynamic>{
  'mxik': instance.mxik,
  'package_code': instance.packageCode,
  'problem': instance.problem,
  'text': instance.text,
  'replacement': instance.replacement,
  'products': instance.products,
  'charges': instance.charges,
};
