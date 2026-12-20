// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'cash.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Cash _$CashFromJson(Map<String, dynamic> json) => Cash(
  purchases: json['purchases'] as String,
  cashOut: json['cash_out'] as String,
  wages: json['wages'] as String,
  total: json['total'] as String,
  byCategory: (json['by_category'] as List<dynamic>)
      .map((e) => ByCategory.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$CashToJson(Cash instance) => <String, dynamic>{
  'purchases': instance.purchases,
  'cash_out': instance.cashOut,
  'wages': instance.wages,
  'total': instance.total,
  'by_category': instance.byCategory,
};
