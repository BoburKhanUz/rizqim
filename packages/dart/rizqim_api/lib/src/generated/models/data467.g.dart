// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data467.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data467 _$Data467FromJson(Map<String, dynamic> json) => Data467(
  totalDebt: json['total_debt'] as String,
  count: (json['count'] as num).toInt(),
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data467ToJson(Data467 instance) => <String, dynamic>{
  'total_debt': instance.totalDebt,
  'count': instance.count,
  'accounts': instance.accounts,
};
