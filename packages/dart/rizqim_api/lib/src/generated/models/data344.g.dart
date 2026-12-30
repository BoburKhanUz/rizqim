// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data344.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data344 _$Data344FromJson(Map<String, dynamic> json) => Data344(
  count: Count9.fromJson(json['count'] as Map<String, dynamic>),
  seesMoney: json['sees_money'] as bool,
  rows: (json['rows'] as List<dynamic>)
      .map((e) => Rows9.fromJson(e as Map<String, dynamic>))
      .toList(),
  totals: json['totals'] == null
      ? null
      : Totals8.fromJson(json['totals'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data344ToJson(Data344 instance) => <String, dynamic>{
  'count': instance.count,
  'sees_money': instance.seesMoney,
  'rows': instance.rows,
  'totals': instance.totals,
};
