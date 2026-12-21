// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data302.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data302 _$Data302FromJson(Map<String, dynamic> json) => Data302(
  totalDebt: json['total_debt'] as String,
  count: (json['count'] as num).toInt(),
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data302ToJson(Data302 instance) => <String, dynamic>{
  'total_debt': instance.totalDebt,
  'count': instance.count,
  'accounts': instance.accounts,
};
