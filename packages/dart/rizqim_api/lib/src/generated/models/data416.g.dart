// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data416.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data416 _$Data416FromJson(Map<String, dynamic> json) => Data416(
  totalDebt: json['total_debt'] as String,
  count: (json['count'] as num).toInt(),
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data416ToJson(Data416 instance) => <String, dynamic>{
  'total_debt': instance.totalDebt,
  'count': instance.count,
  'accounts': instance.accounts,
};
