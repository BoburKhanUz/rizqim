// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data361.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data361 _$Data361FromJson(Map<String, dynamic> json) => Data361(
  branchId: (json['branch_id'] as num).toInt(),
  seesMoney: json['sees_money'] as bool,
  balances: (json['balances'] as List<dynamic>)
      .map((e) => Balances.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary9.fromJson(json['summary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data361ToJson(Data361 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sees_money': instance.seesMoney,
  'balances': instance.balances,
  'summary': instance.summary,
};
